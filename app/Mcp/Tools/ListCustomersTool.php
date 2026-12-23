<?php

namespace App\Mcp\Tools;

use App\Models\Contact;
use App\Models\Invoice;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_customers')]
#[Description('Search active customers by name, email or GSTIN. Returns each customer id, name, GSTIN, email, phone and unpaid balance in INR. Use the id with create_draft_invoice.')]
#[IsReadOnly]
class ListCustomersTool extends KhataFlowTool
{
    public function handle(Request $request): Response
    {
        $context = $this->context($request, 'customers.view');
        if ($context instanceof Response) {
            return $context;
        }

        $input = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'limit' => ['nullable', 'integer', 'between:1,50'],
        ]);

        $customers = Contact::ofType(Contact::CUSTOMER)
            ->where('is_active', true)
            ->when($input['search'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('display_name', 'like', "%{$s}%")
                ->orWhere('email', 'like', "%{$s}%")
                ->orWhere('gstin', 'like', "%{$s}%")))
            ->orderBy('display_name')
            ->limit($input['limit'] ?? 20)
            ->get(['id', 'display_name', 'gstin', 'email', 'phone']);

        $balances = Invoice::unpaid()
            ->whereIn('contact_id', $customers->pluck('id'))
            ->groupBy('contact_id')
            ->selectRaw('contact_id, SUM(balance_due) as balance')
            ->pluck('balance', 'contact_id');

        return Response::json($customers->map(fn (Contact $c) => [
            'id' => $c->id,
            'name' => $c->display_name,
            'gstin' => $c->gstin,
            'email' => $c->email,
            'phone' => $c->phone,
            'balance_due' => (string) ($balances[$c->id] ?? '0.00'),
        ])->values());
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Part of the customer name, email or GSTIN.'),
            'limit' => $schema->integer()->min(1)->max(50)->default(20)->description('Most customers to return.'),
        ];
    }
}