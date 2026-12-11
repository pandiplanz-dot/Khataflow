<?php

namespace App\Http\Controllers\Organization;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller implements HasMiddleware
{
    /** Subject types shown in the filter, with the page each one links to. */
    public const TYPES = [
        'invoice' => ['Invoice', 'invoices.show'],
        'estimate' => ['Estimate', 'estimates.show'],
        'credit_note' => ['Credit note', 'credit-notes.show'],
        'payment' => ['Payment received', null],
        'bill' => ['Bill', 'bills.show'],
        'vendor_payment' => ['Payment made', null],
        'expense' => ['Expense', 'expenses.edit'],
        'recurring_invoice' => ['Recurring invoice', 'recurring-invoices.show'],
        'contact' => ['Customer / vendor', null],
        'item' => ['Item', 'items.edit'],
        'journal_entry' => ['Manual journal', 'journals.show'],
        'account' => ['Account', 'accounts.show'],
        'user' => ['User access', null],
        'company' => ['Company settings', null],
        'tax_rate' => ['Tax rate', null],
        'payment_term' => ['Payment term', null],
        'payment_mode' => ['Payment mode', null],
        'unit' => ['Unit', null],
        'expense_category' => ['Expense category', null],
        'reminder_rule' => ['Reminder', null],
    ];

    public static function middleware(): array
    {
        return [new Middleware('permission:audit.view')];
    }

    public function index(Request $request): Response
    {
        $type = array_key_exists($request->query('type'), self::TYPES) ? $request->query('type') : '';
        $userId = $request->integer('user') ?: null;
        $search = trim((string) $request->query('search', ''));

        $logs = ActivityLog::query()
            ->when($type, fn ($q) => $q->where('subject_type', $type))
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->when($search !== '', fn ($q) => $q->where('subject_label', 'like', "%{$search}%"))
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (ActivityLog $log) => self::present($log));

        return Inertia::render('organization/audit-log', [
            'logs' => $logs,
            'filters' => ['type' => $type, 'user' => $userId, 'search' => $search],
            'types' => array_map(fn ($t) => $t[0], self::TYPES),
            'users' => $request->user()->currentCompany->users()->orderBy('name')->get(['users.id', 'users.name']),
        ]);
    }

    public static function present(ActivityLog $log): array
    {
        [$label, $route] = self::TYPES[$log->subject_type] ?? [str_replace('_', ' ', ucfirst($log->subject_type)), null];

        return [
            'id' => $log->id,
            'at' => $log->created_at->toIso8601String(),
            'user' => $log->user_name ?? 'System',
            'event' => $log->event,
            'type' => $label,
            'label' => $log->subject_label,
            'url' => $route && $log->subject_id && $log->event !== 'deleted' ? route($route, $log->subject_id) : null,
            'changes' => $log->changes ?? [],
            'ip' => $log->ip_address,
        ];
    }
}
