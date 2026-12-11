<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\Company;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class BillService
{
    public function __construct(private InvoiceCalculator $calculator, private DocumentLines $documentLines) {}

    public function create(Company $company, User $user, array $data, array $lines): Bill
    {
        return DB::transaction(fn () => $this->fillAndSave(
            new Bill(['status' => Bill::OPEN, 'created_by' => $user->id]), $company, $data, $lines,
        ));
    }

    public function update(Bill $bill, Company $company, array $data, array $lines): Bill
    {
        return DB::transaction(fn () => $this->fillAndSave($bill, $company, $data, $lines));
    }

    /** Overseas vendors are imports (inter-state); otherwise compare the vendor's state with ours. */
    public static function isInterState(Contact $vendor, Company $company, ?int $sourceOfSupplyId): bool
    {
        if ($vendor->gst_treatment === 'overseas') {
            return true;
        }

        return $sourceOfSupplyId !== null && $sourceOfSupplyId !== $company->state_id;
    }

    private function fillAndSave(Bill $bill, Company $company, array $data, array $lines): Bill
    {
        $vendor = Contact::findOrFail($data['contact_id']);
        $interState = self::isInterState($vendor, $company, $data['source_of_supply_id'] ?? null);
        $chargesTax = in_array($vendor->gst_treatment, Bill::TAX_CHARGING_TREATMENTS, true);

        $result = $this->calculator->calculate(
            $this->documentLines->prepare($lines),
            $interState,
            $chargesTax,
            (bool) $company->round_off_total,
        );

        $bill->fill($data + DocumentLines::totals($result) + [
            'is_inter_state' => $interState,
            'charges_tax' => $chargesTax,
            'vendor_name' => $vendor->company_name ?: $vendor->display_name,
            'vendor_gstin' => $vendor->gstin,
            'vendor_gst_treatment' => $vendor->gst_treatment,
            'billing_address' => $vendor->addressText('billing'),
            'balance_due' => $result['total'],
        ]);
        $bill->save();

        $bill->items()->delete();
        foreach ($result['lines'] as $position => $line) {
            $bill->items()->create(['position' => $position + 1] + $line);
        }

        return $bill;
    }
}
