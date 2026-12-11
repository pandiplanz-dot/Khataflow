<?php

namespace App\Http\Controllers\Organization;

use App\Http\Controllers\Controller;
use App\Models\ReminderRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ReminderRuleController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:company.manage')];
    }

    public function index(): Response
    {
        $sent = \DB::table('invoice_reminders')->whereNotNull('reminder_rule_id')
            ->groupBy('reminder_rule_id')->selectRaw('reminder_rule_id, COUNT(*) n')->pluck('n', 'reminder_rule_id');

        return Inertia::render('organization/reminders', [
            'rules' => ReminderRule::orderBy('days')->get()->map(fn (ReminderRule $r) => [
                ...$r->only(['id', 'days', 'subject', 'body', 'is_active']),
                'label' => $r->label(),
                'sent_count' => (int) ($sent[$r->id] ?? 0),
            ]),
            'placeholders' => ReminderRule::PLACEHOLDERS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $rule = ReminderRule::create($this->validated($request));

        return back()->with('success', "Reminder “{$rule->label()}” added.");
    }

    public function update(Request $request, ReminderRule $reminderRule): RedirectResponse
    {
        // The switch in the list sends only is_active.
        $data = $request->has('subject')
            ? $this->validated($request, $reminderRule)
            : $request->validate(['is_active' => ['required', 'boolean']]);
        $reminderRule->update($data);

        return back()->with('success', $reminderRule->is_active ? "Reminder “{$reminderRule->label()}” is on." : "Reminder “{$reminderRule->label()}” is off.");
    }

    public function destroy(ReminderRule $reminderRule): RedirectResponse
    {
        $reminderRule->delete();

        return back()->with('success', "Reminder “{$reminderRule->label()}” deleted.");
    }

    private function validated(Request $request, ?ReminderRule $rule = null): array
    {
        $data = $request->validate([
            'when' => ['required', 'in:before,on,after'],
            'day_count' => ['required_unless:when,on', 'nullable', 'integer', 'between:1,365'],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
            'is_active' => ['boolean'],
        ], ['day_count.required_unless' => 'Enter the number of days.']);

        $days = match ($data['when']) {
            'before' => -$data['day_count'],
            'on' => 0,
            default => (int) $data['day_count'],
        };

        validator(['days' => $days], [
            'days' => [Rule::unique('reminder_rules')->where('company_id', $request->user()->current_company_id)->ignore($rule?->id)],
        ], ['days.unique' => 'There is already a reminder for this day.'])->validate();

        return ['days' => $days, 'subject' => $data['subject'], 'body' => $data['body'], 'is_active' => $request->boolean('is_active')];
    }
}
