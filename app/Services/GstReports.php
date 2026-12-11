<?php

namespace App\Services;

use App\Models\Company;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Figures for the monthly GST returns, worked out from saved documents.
 *
 * GSTR-1 (outward supplies) groups invoices the way the GST portal asks for them: B2B by
 * invoice, B2C large by invoice, B2C small summarised by state and rate, exports, credit notes
 * and an HSN summary. GSTR-3B is the tax summary: output tax less input tax credit.
 *
 * This is a preparation aid. It does not file anything, and it leaves out reverse charge,
 * advances, amendments and the order in which credit must be set off.
 */
class GstReports
{
    /** Inter-state invoices to unregistered buyers above this value are reported one by one (B2C large). */
    public const B2CL_LIMIT = 100000;

    private const ISSUED = ['sent', 'partially_paid', 'paid'];

    private const ZERO_RATED = ['overseas', 'sez'];

    public function gstr1(Company $company, CarbonInterface $from, CarbonInterface $to): array
    {
        $invoices = $this->invoices($company, $from, $to);
        $hasGstin = fn ($i) => filled($i->customer_gstin) && ! in_array($i->customer_gst_treatment, self::ZERO_RATED, true);

        $b2b = $invoices->filter($hasGstin)->values();
        $exports = $invoices->filter(fn ($i) => in_array($i->customer_gst_treatment, self::ZERO_RATED, true))->values();
        $unregistered = $invoices->reject($hasGstin)->reject(fn ($i) => in_array($i->customer_gst_treatment, self::ZERO_RATED, true));
        $b2cl = $unregistered->filter(fn ($i) => $i->is_inter_state && (float) $i->total > self::B2CL_LIMIT)->values();
        $b2csIds = $unregistered->reject(fn ($i) => $i->is_inter_state && (float) $i->total > self::B2CL_LIMIT)->pluck('id');

        return [
            'b2b' => $b2b->map(fn ($i) => $this->invoiceRow($i))->all(),
            'b2cl' => $b2cl->map(fn ($i) => $this->invoiceRow($i))->all(),
            'b2cs' => $this->b2cs($b2csIds),
            'exports' => $exports->map(fn ($i) => $this->invoiceRow($i))->all(),
            'creditNotes' => $this->creditNotes($company, $from, $to),
            'hsn' => $this->hsnSummary($company, $from, $to),
            'nilExempt' => $this->nilExempt($invoices->pluck('id')),
            'totals' => $this->sum($invoices, ['taxable' => 'subtotal', 'igst' => 'igst_total', 'cgst' => 'cgst_total', 'sgst' => 'sgst_total', 'value' => 'total']) + ['count' => $invoices->count()],
        ];
    }

    public function gstr3b(Company $company, CarbonInterface $from, CarbonInterface $to): array
    {
        $invoiceIds = $this->invoices($company, $from, $to)->pluck('id');
        $notes = DB::table('credit_notes')->where('company_id', $company->id)
            ->whereBetween('credit_note_date', [$from->toDateString(), $to->toDateString()])->pluck('id');

        // 3.1 Outward supplies, net of credit notes, split by kind of supply.
        $outward = fn (string $table, string $fk, Collection $ids, array $preferences, ?bool $zeroRated) => DB::table("{$table} as l")
            ->join(str_replace('_items', 's', $table).' as d', 'd.id', '=', "l.{$fk}")
            ->whereIn("l.{$fk}", $ids)
            ->whereIn('l.tax_preference', $preferences)
            ->when($zeroRated === true, fn ($q) => $q->whereIn('d.customer_gst_treatment', self::ZERO_RATED))
            ->when($zeroRated === false, fn ($q) => $q->whereNotIn('d.customer_gst_treatment', self::ZERO_RATED))
            ->selectRaw('COALESCE(SUM(l.taxable_amount),0) taxable, COALESCE(SUM(l.igst_amount),0) igst, COALESCE(SUM(l.cgst_amount),0) cgst, COALESCE(SUM(l.sgst_amount),0) sgst')
            ->first();

        $net = function (array $preferences, ?bool $zeroRated) use ($outward, $invoiceIds, $notes) {
            $sales = $outward('invoice_items', 'invoice_id', $invoiceIds, $preferences, $zeroRated);
            $returns = $outward('credit_note_items', 'credit_note_id', $notes, $preferences, $zeroRated);

            return collect(['taxable', 'igst', 'cgst', 'sgst'])->mapWithKeys(fn ($k) => [
                $k => Ledger::rupees(Ledger::paise($sales->{$k}) - Ledger::paise($returns->{$k})),
            ])->all();
        };

        $outwardTaxable = $net(['taxable'], false);
        $zeroRated = $net(['taxable'], true);
        $nilExempt = $net(['exempt', 'nil_rated'], null);
        $nonGst = $net(['non_gst'], null);

        // 4. Input tax credit from bills and expenses.
        $bills = DB::table('bills')->where('company_id', $company->id)->where('charges_tax', true)
            ->whereBetween('bill_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('COALESCE(SUM(igst_total),0) igst, COALESCE(SUM(cgst_total),0) cgst, COALESCE(SUM(sgst_total),0) sgst')->first();
        $expenses = DB::table('expenses')->where('company_id', $company->id)
            ->whereBetween('expense_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('COALESCE(SUM(igst_amount),0) igst, COALESCE(SUM(cgst_amount),0) cgst, COALESCE(SUM(sgst_amount),0) sgst')->first();

        $rows = [];
        foreach (['igst' => 'IGST', 'cgst' => 'CGST', 'sgst' => 'SGST'] as $head => $label) {
            $output = Ledger::paise($outwardTaxable[$head]) + Ledger::paise($zeroRated[$head]);
            $credit = Ledger::paise($bills->{$head}) + Ledger::paise($expenses->{$head});
            $rows[] = [
                'head' => $label,
                'output' => Ledger::rupees($output),
                'itc_bills' => Ledger::rupees(Ledger::paise($bills->{$head})),
                'itc_expenses' => Ledger::rupees(Ledger::paise($expenses->{$head})),
                'itc' => Ledger::rupees($credit),
                'payable' => Ledger::rupees(max($output - $credit, 0)),
                'carry_forward' => Ledger::rupees(max($credit - $output, 0)),
            ];
        }

        return [
            'outward' => [
                ['label' => '(a) Outward taxable supplies (other than zero rated, nil rated and exempted)'] + $outwardTaxable,
                ['label' => '(b) Outward taxable supplies (zero rated: exports and SEZ)'] + $zeroRated,
                ['label' => '(c) Other outward supplies (nil rated, exempted)'] + $nilExempt,
                ['label' => '(e) Non-GST outward supplies'] + $nonGst,
            ],
            'tax' => $rows,
            'totalPayable' => Ledger::rupees(array_sum(array_map(fn ($r) => Ledger::paise($r['payable']), $rows))),
        ];
    }

    /** Unpaid invoices or bills by customer/vendor, split by how far past the due date they are. */
    public function ageing(Company $company, string $kind, CarbonInterface $asOf): array
    {
        [$table, $dateColumn, $nameColumn, $statuses] = $kind === 'payables'
            ? ['bills', 'bill_date', 'vendor_name', ['open', 'partially_paid']]
            : ['invoices', 'invoice_date', 'customer_name', ['sent', 'partially_paid']];

        $buckets = ['current' => 'Not yet due', 'd1_15' => '1–15 days', 'd16_30' => '16–30 days', 'd31_45' => '31–45 days', 'd45_plus' => 'Over 45 days'];

        $documents = DB::table($table)->where('company_id', $company->id)->whereIn('status', $statuses)
            ->where('balance_due', '>', 0)->where($dateColumn, '<=', $asOf->toDateString())
            ->get(['contact_id', $nameColumn.' as name', 'due_date', 'balance_due']);

        $rows = [];
        $totals = array_fill_keys(array_keys($buckets), 0) + ['total' => 0];
        foreach ($documents as $d) {
            $days = (int) floor((strtotime($asOf->toDateString()) - strtotime($d->due_date)) / 86400);
            $bucket = match (true) {
                $days <= 0 => 'current',
                $days <= 15 => 'd1_15',
                $days <= 30 => 'd16_30',
                $days <= 45 => 'd31_45',
                default => 'd45_plus',
            };
            $paise = Ledger::paise($d->balance_due);
            $rows[$d->contact_id] ??= ['contact_id' => $d->contact_id, 'name' => $d->name, 'count' => 0] + array_fill_keys(array_keys($buckets), 0) + ['total' => 0];
            $rows[$d->contact_id][$bucket] += $paise;
            $rows[$d->contact_id]['total'] += $paise;
            $rows[$d->contact_id]['count']++;
            $totals[$bucket] += $paise;
            $totals['total'] += $paise;
        }

        $money = fn (array $row) => array_map(fn ($v) => is_int($v) ? Ledger::rupees($v) : $v, $row);
        usort($rows, fn ($a, $b) => $b['total'] <=> $a['total']);

        return [
            'buckets' => $buckets,
            'rows' => array_map(fn ($r) => array_merge($money($r), ['contact_id' => $r['contact_id'], 'count' => $r['count']]), $rows),
            'totals' => $money($totals),
        ];
    }

    private function invoices(Company $company, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return DB::table('invoices as i')
            ->leftJoin('states as s', 's.id', '=', 'i.place_of_supply_id')
            ->where('i.company_id', $company->id)
            ->whereIn('i.status', self::ISSUED)
            ->whereBetween('i.invoice_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('i.invoice_date')->orderBy('i.id')
            ->get(['i.id', 'i.invoice_number', 'i.invoice_date', 'i.customer_name', 'i.customer_gstin', 'i.customer_gst_treatment',
                'i.is_inter_state', 'i.subtotal', 'i.igst_total', 'i.cgst_total', 'i.sgst_total', 'i.total',
                's.name as state_name', 's.gst_code as state_code']);
    }

    private function invoiceRow(object $i): array
    {
        return [
            'id' => $i->id,
            'number' => $i->invoice_number,
            'date' => $i->invoice_date,
            'name' => $i->customer_name,
            'gstin' => $i->customer_gstin,
            'place_of_supply' => $i->state_code ? "{$i->state_code}-{$i->state_name}" : '96-Other Countries',
            'value' => $i->total,
            'taxable' => $i->subtotal,
            'igst' => $i->igst_total,
            'cgst' => $i->cgst_total,
            'sgst' => $i->sgst_total,
        ];
    }

    /** B2C small: taxable lines grouped by place of supply and rate. */
    private function b2cs(Collection $invoiceIds): array
    {
        return DB::table('invoice_items as l')
            ->join('invoices as i', 'i.id', '=', 'l.invoice_id')
            ->leftJoin('states as s', 's.id', '=', 'i.place_of_supply_id')
            ->whereIn('l.invoice_id', $invoiceIds)
            ->where('l.tax_preference', 'taxable')
            ->groupBy('s.gst_code', 's.name', 'l.tax_rate', 'i.is_inter_state')
            ->orderBy('s.gst_code')->orderBy('l.tax_rate')
            ->selectRaw('s.gst_code, s.name, l.tax_rate, i.is_inter_state, SUM(l.taxable_amount) taxable, SUM(l.igst_amount) igst, SUM(l.cgst_amount) cgst, SUM(l.sgst_amount) sgst')
            ->get()
            ->map(fn ($r) => [
                'place_of_supply' => "{$r->gst_code}-{$r->name}",
                'type' => $r->is_inter_state ? 'Inter-state' : 'Intra-state',
                'rate' => $r->tax_rate,
                'taxable' => self::money($r->taxable),
                'igst' => self::money($r->igst),
                'cgst' => self::money($r->cgst),
                'sgst' => self::money($r->sgst),
            ])->all();
    }

    private function creditNotes(Company $company, CarbonInterface $from, CarbonInterface $to): array
    {
        return DB::table('credit_notes as n')
            ->join('invoices as i', 'i.id', '=', 'n.invoice_id')
            ->where('n.company_id', $company->id)
            ->whereBetween('n.credit_note_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('n.credit_note_date')
            ->get(['n.id', 'n.credit_note_number', 'n.credit_note_date', 'n.customer_name', 'n.customer_gstin', 'n.subtotal', 'n.igst_total', 'n.cgst_total', 'n.sgst_total', 'n.total', 'i.invoice_number', 'i.invoice_date'])
            ->map(fn ($n) => [
                'id' => $n->id,
                'number' => $n->credit_note_number,
                'date' => $n->credit_note_date,
                'name' => $n->customer_name,
                'gstin' => $n->customer_gstin,
                'registered' => filled($n->customer_gstin),
                'invoice' => $n->invoice_number,
                'invoice_date' => $n->invoice_date,
                'value' => $n->total,
                'taxable' => $n->subtotal,
                'igst' => $n->igst_total,
                'cgst' => $n->cgst_total,
                'sgst' => $n->sgst_total,
            ])->all();
    }

    private function hsnSummary(Company $company, CarbonInterface $from, CarbonInterface $to): array
    {
        return DB::table('invoice_items as l')
            ->join('invoices as i', 'i.id', '=', 'l.invoice_id')
            ->leftJoin('units as u', fn ($j) => $j->on('u.name', '=', 'l.unit')->on('u.company_id', '=', 'i.company_id'))
            ->where('i.company_id', $company->id)
            ->whereIn('i.status', self::ISSUED)
            ->whereBetween('i.invoice_date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('l.hsn_sac', 'u.uqc')
            ->orderBy('l.hsn_sac')
            ->selectRaw('l.hsn_sac, u.uqc, MIN(l.name) as description, SUM(l.quantity) qty, SUM(l.taxable_amount) taxable, SUM(l.igst_amount) igst, SUM(l.cgst_amount) cgst, SUM(l.sgst_amount) sgst')
            ->get()
            ->map(fn ($r) => [
                'hsn' => $r->hsn_sac ?: '—',
                'description' => $r->description,
                'uqc' => $r->uqc ?: 'OTH',
                'quantity' => rtrim(rtrim(number_format((float) $r->qty, 3, '.', ''), '0'), '.'),
                'taxable' => self::money($r->taxable),
                'igst' => self::money($r->igst),
                'cgst' => self::money($r->cgst),
                'sgst' => self::money($r->sgst),
                'total' => self::money((float) $r->taxable + (float) $r->igst + (float) $r->cgst + (float) $r->sgst),
            ])->all();
    }

    private function nilExempt(Collection $invoiceIds): array
    {
        $rows = DB::table('invoice_items as l')->join('invoices as i', 'i.id', '=', 'l.invoice_id')
            ->whereIn('l.invoice_id', $invoiceIds)->whereIn('l.tax_preference', ['exempt', 'nil_rated', 'non_gst'])
            ->groupBy('l.tax_preference')->selectRaw('l.tax_preference, SUM(l.taxable_amount) amount')->pluck('amount', 'tax_preference');

        return ['nil_rated' => self::money($rows['nil_rated'] ?? 0), 'exempt' => self::money($rows['exempt'] ?? 0), 'non_gst' => self::money($rows['non_gst'] ?? 0)];
    }

    private function sum(Collection $rows, array $fields): array
    {
        return array_map(fn ($column) => Ledger::rupees($rows->sum(fn ($r) => Ledger::paise($r->{$column}))), $fields);
    }

    private static function money($value): string
    {
        return Ledger::rupees(Ledger::paise($value));
    }
}
