<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Estimate;
use App\Models\Item;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Saves a checked sales order as a draft estimate, adding the customer and any new items first.
 * All of it is saved, or none of it. Amounts are always recalculated by the estimate service.
 */
class SalesOrderImporter
{
    /** Unit names other software uses, and the GST unit code each one means. */
    private const UNIT_CODES = ['PKT' => 'PAC', 'PACKET' => 'PAC', 'PACK' => 'PAC', 'PC' => 'PCS', 'PIECE' => 'PCS', 'PIECES' => 'PCS', 'NO' => 'NOS', 'DOZEN' => 'DOZ', 'KG' => 'KGS'];

    public function __construct(private EstimateService $estimates) {}

    /** @return array{estimate: Estimate, items: int} the draft and how many items were added */
    public function import(Company $company, User $user, array $data, array $lines, ?array $newCustomer, bool $addItems): array
    {
        return DB::transaction(function () use ($company, $user, $data, $lines, $newCustomer, $addItems) {
            if ($newCustomer) {
                $data['contact_id'] = Contact::create([
                    'company_id' => $company->id,
                    'type' => Contact::CUSTOMER,
                    'contact_type' => 'business',
                    'display_name' => $newCustomer['name'],
                    'gst_treatment' => 'unregistered',
                    'place_of_supply_id' => $newCustomer['place_of_supply_id'],
                ])->id;
            }

            [$lines, $added] = $this->linkItems($lines, $addItems, $user->can('company.manage'));

            return ['estimate' => $this->estimates->create($company, $user, $data, $lines), 'items' => $added];
        });
    }

    /**
     * Point each line at the item with the same name. An existing item is never changed; a new
     * one takes its price, HSN and GST from the first line that names it.
     */
    private function linkItems(array $lines, bool $addItems, bool $addUnits): array
    {
        $key = fn (string $name) => mb_strtolower(trim($name));
        $ids = Item::pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [$key($name) => $id])->all();
        $added = 0;

        foreach ($lines as &$line) {
            $name = $key($line['name']);
            if (! isset($ids[$name]) && $addItems) {
                $ids[$name] = Item::create([
                    'type' => Item::GOODS,
                    'name' => trim($line['name']),
                    'unit_id' => $this->unitId($line['unit'] ?? null, $addUnits),
                    'hsn_sac' => $line['hsn_sac'],
                    'tax_preference' => $line['tax_preference'],
                    'tax_rate_id' => $line['tax_rate_id'],
                    'is_sellable' => true,
                    'selling_price' => $line['rate'],
                ])->id;
                $added++;
            }
            $line['item_id'] = $ids[$name] ?? null;
        }

        return [$lines, $added];
    }

    private function unitId(?string $name, bool $create): ?int
    {
        $name = trim((string) $name, " .\t");
        if ($name === '') {
            return null;
        }
        $codes = config('khataflow.uqc');
        $upper = strtoupper($name);
        $code = self::UNIT_CODES[$upper] ?? (isset($codes[$upper]) ? $upper : null);

        $unit = Unit::where('name', $name)->first() ?? ($code ? Unit::where('uqc', $code)->first() : null);
        if (! $unit && $create) {
            $unit = Unit::create(['name' => ucfirst(strtolower($name)), 'uqc' => $code ?? 'OTH']);
        }

        return $unit?->id;
    }

    /** What the preview needs to match each line to: the company's rates, keyed by percentage. */
    public static function taxFor(?string $percent): array
    {
        if ($percent === null) {
            return ['tax_preference' => null, 'tax_rate_id' => null];
        }
        if ((float) $percent === 0.0) {
            return ['tax_preference' => 'nil_rated', 'tax_rate_id' => null];
        }

        return ['tax_preference' => 'taxable', 'tax_rate_id' => TaxRate::where('rate', $percent)->value('id')];
    }
}
