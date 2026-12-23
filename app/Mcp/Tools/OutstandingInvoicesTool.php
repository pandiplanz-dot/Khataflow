<?php

namespace App\Mcp\Tools;

use App\Models\Invoice;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('outstanding_invoices')]
#[Description('Unpaid invoices (sent or partially paid), oldest due date first, with balance due in INR and days overdue. Set overdue_only to list only invoices past their due date.')]
#[IsReadOnly]
class OutstandingInvoicesTool extends KhataFlowTool
{
    public function handle(Request $request): Response
    {
        $context = $this->context($request, 'invoices.view');
        if ($context instanceof Response) {
            return $context;
        }

        $input = $request->validate([
            'overdue_only' => ['nullable', 'boolean'],
            'customer_id' => ['nullable', 'integer'],
            'limit' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $invoices = Invoice::query()
            ->when($input['overdue_only'] ?? false, fn ($q) => $q->overdue(), fn ($q) => $q->unpaid())
            ->when($input['customer_id'] ?? null, fn ($q, $id) => $q->where('contact_id', $id))
            ->orderBy('due_date')
            ->limit($input['limit'] ?? 25)
            ->get();

        return Response::json($invoices->map(fn (Invoice $i) => [
            'invoice_number' => $i->invoice_number,
            'customer' => $i->customer_name,
            'invoice_date' => $i->invoice_date->toDateString(),
            'due_date' => $i->due_date->toDateString(),
            'days_overdue' => max(0, (int) $i->due_date->diffInDays(today(), false)),
            'total' => (string) $i->total,
            'balance_due' => (string) $i->balance_due,
            'status' => $i->display_status,
        ])->values());
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'overdue_only' => $schema->boolean()->default(false)->description('Only invoices past their due date.'),
            'customer_id' => $schema->integer()->description('Only this customer (id from list_customers).'),
            'limit' => $schema->integer()->min(1)->max(100)->default(25),
        ];
    }
}