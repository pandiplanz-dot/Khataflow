<?php

namespace App\Services;

use App\Support\XlsxSheet;
use DateTimeImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Reads a sales order or quotation exported to Excel (the Tally print layout): seller and
 * buyer details at the top, a table of goods, then the totals.
 *
 * Nothing is saved here. Values come back as written in the file, including the file's own
 * amounts, so the preview can point out rows that do not add up.
 */
class SalesOrderReader
{
    /** The most lines one estimate can hold. */
    public const MAX_LINES = 200;

    /** Headings of each column, best match first ("To Bill" wins over a plain "Quantity"). */
    private const COLUMNS = [
        'name' => ['descriptionofgoods', 'descriptionofgoodsandservices', 'description', 'itemname', 'item', 'particulars', 'productname', 'product'],
        'hsn' => ['hsnsac', 'hsnsaccode', 'hsncode', 'hsn'],
        'gst' => ['gstrate', 'gst', 'taxrate'],
        'quantity' => ['quantitytobill', 'tobill', 'billed', 'quantity', 'qty', 'tobilled'],
        'rate' => ['rate', 'price', 'unitprice'],
        'unit' => ['per', 'unit', 'uom'],
        'discount' => ['disc', 'discount'],
        'amount' => ['amount', 'total'],
    ];

    private const DATE_FORMATS = ['j-M-y', 'j-M-Y', 'j/n/Y', 'j-n-Y', 'j.n.Y', 'Y-m-d', 'j/n/y', 'j M Y'];

    /** @return array{seller_gstin: ?string, reference: ?string, date: ?string, buyer: ?string, buyer_state_code: ?string, lines: list<array>, totals: array} */
    public function read(UploadedFile $file): array
    {
        try {
            $rows = XlsxSheet::read($file->getRealPath());
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        [$headerRow, $columns] = $this->findHeader($rows);
        $top = array_filter($rows, fn (int $n) => $n < $headerRow, ARRAY_FILTER_USE_KEY);
        [$lines, $lastRow] = $this->lines($rows, $headerRow, $columns);

        if ($lines === []) {
            throw ValidationException::withMessages(['file' => 'No goods were found below the table headings.']);
        }
        if (count($lines) > self::MAX_LINES) {
            throw ValidationException::withMessages(['file' => 'The file has more than '.self::MAX_LINES.' items. Split it into smaller files.']);
        }

        return $this->heading($top) + [
            'lines' => $lines,
            'totals' => $this->totals($rows, $lastRow, $columns),
        ];
    }

    /**
     * The headings may be spread over two rows ("Quantity" above "To Ship" and "To Bill"),
     * so each column is recognised by both rows together or by either one alone.
     *
     * @return array{0: int, 1: array<string, string>} header row and field => column letters
     */
    private function findHeader(array $rows): array
    {
        foreach (array_slice(array_keys($rows), 0, 60) as $n) {
            $below = $rows[$n + 1] ?? [];
            $found = [];
            foreach (array_keys($rows[$n] + $below) as $column) {
                $own = $this->label($rows[$n][$column] ?? '');
                $next = $this->label($below[$column] ?? '');
                foreach (array_filter([$own.$next, $own, $next]) as $label) {
                    $matched = false;
                    foreach (self::COLUMNS as $field => $names) {
                        $rank = array_search($label, $names, true);
                        if ($rank === false) {
                            continue;
                        }
                        $matched = true;
                        if (! isset($found[$field]) || $rank < $found[$field][0]) {
                            $found[$field] = [$rank, $column];
                        }
                    }
                    if ($matched) {
                        break; // "GST" over "Rate" is the GST rate, not also the price
                    }
                }
            }
            // The heading row itself must name the goods, or the row above it would match first.
            if (isset($found['name'], $found['quantity'], $found['rate']) && isset($rows[$n][$found['name'][1]])) {
                return [$n, array_map(fn (array $f) => $f[1], $found)];
            }
        }

        throw ValidationException::withMessages([
            'file' => 'Could not find the table of goods. The sheet needs headings for Description of Goods, Quantity and Rate.',
        ]);
    }

    /** @return array{0: list<array>, 1: int} the lines and the last row they used */
    private function lines(array $rows, int $headerRow, array $columns): array
    {
        $lines = [];
        $last = $headerRow;
        foreach ($rows as $n => $cells) {
            if ($n <= $headerRow) {
                continue;
            }
            $cell = fn (string $field) => isset($columns[$field]) ? ($cells[$columns[$field]] ?? '') : '';
            $name = $cell('name');
            $label = $this->label($name);
            if (in_array($label, ['total', 'grandtotal', 'subtotal'], true)) {
                break;
            }
            $isTax = preg_match('/^(output)?(cgst|sgst|igst|roundingoff|roundoff|roundedoff)/', $label) === 1;
            $hasNumbers = $cell('quantity') !== '' || $cell('rate') !== '' || $cell('amount') !== '';
            if ($name === '' || $isTax || ! $hasNumbers || $cell('quantity').$cell('rate') !== '' && $this->number($cell('quantity').$cell('rate')) === null) {
                continue; // blank rows, tax rows and the second heading row
            }

            [$quantity, $quantityUnit] = $this->quantity($cell('quantity'));
            $hsn = preg_replace('/\D/', '', $cell('hsn'));
            $lines[] = [
                'row' => $n,
                'name' => mb_substr($name, 0, 150),
                'hsn_sac' => $hsn,
                'gst_rate' => $this->number($cell('gst')),
                'quantity' => $quantity ?? '',
                'quantity_unit' => $quantityUnit,
                'unit' => mb_substr($cell('unit') ?: $quantityUnit, 0, 30),
                'rate' => $this->number($cell('rate')) ?? '',
                'discount_percent' => $this->number($cell('discount')) ?? '0',
                'file_amount' => $this->number($cell('amount')),
            ];
            $last = $n;
        }

        return [$lines, $last];
    }

    /** The file's own totals: the first unnamed amount is the subtotal, "Total" the grand total. */
    private function totals(array $rows, int $lastRow, array $columns): array
    {
        $totals = ['subtotal' => null, 'tax' => null, 'total' => null];
        $amountColumn = $columns['amount'] ?? null;
        foreach ($rows as $n => $cells) {
            if ($n <= $lastRow || $amountColumn === null || ! isset($cells[$amountColumn])) {
                continue;
            }
            $amount = $this->number($cells[$amountColumn]);
            unset($cells[$amountColumn]);
            $label = $this->label(implode(' ', $cells));
            if ($amount === null) {
                continue;
            }
            if ($label === '' || $label === 'subtotal') {
                $totals['subtotal'] ??= $amount;
            } elseif (preg_match('/^(output)?(cgst|sgst|igst)/', $label)) {
                $totals['tax'] = $this->trim((float) $totals['tax'] + (float) $amount);
            } elseif (preg_match('/^(grand)?total/', $label)) {
                $totals['total'] ??= $amount;
            }
        }

        return $totals;
    }

    private function heading(array $rows): array
    {
        $heading = ['seller_gstin' => null, 'reference' => null, 'date' => null, 'buyer' => null, 'buyer_state_code' => null];
        $buyerRow = null;
        foreach ($rows as $n => $cells) {
            foreach ($cells as $column => $value) {
                $label = $this->label($value);
                $below = $rows[$n + 1][$column] ?? null;
                if (in_array($label, ['voucherno', 'quotationno', 'orderno', 'invoiceno'], true)) {
                    $heading['reference'] ??= $below !== null ? mb_substr($below, 0, 60) : null;
                } elseif (in_array($label, ['dated', 'date'], true)) {
                    $heading['date'] ??= $below !== null ? $this->date($below) : null;
                } elseif ($buyerRow === null && preg_match('/^buyer(billto)?$/', $label)) {
                    $buyerRow = $n;
                    $heading['buyer'] = $below !== null ? mb_substr($below, 0, 150) : null;
                }
            }
            $text = implode(' ', $cells);
            if ($buyerRow === null && preg_match('/\b\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]\b/', $text, $m)) {
                $heading['seller_gstin'] ??= $m[0];
            }
            if ($buyerRow !== null && preg_match('/Code\s*:\s*(\d{2})\b/i', $text, $m)) {
                $heading['buyer_state_code'] ??= $m[1];
            }
        }

        return $heading;
    }

    /** "10 pcs" → ["10", "pcs"]. */
    private function quantity(string $value): array
    {
        return preg_match('/^([\d,]*\.?\d+)\s*([a-z.]*)/i', $value, $m) ? [$this->number($m[1]), $m[2]] : [null, ''];
    }

    /** "1,234.50", "18 %" or Excel's 4.5999999999999996 → a plain number, or null when there is none. */
    private function number(string $value): ?string
    {
        if (! preg_match('/^[^\d.-]*(-?[\d,]*\.?\d+(?:E[+-]?\d+)?)/i', $value, $m)) {
            return null;
        }

        return $this->trim((float) str_replace(',', '', $m[1]));
    }

    private function trim(float $number): string
    {
        $text = number_format($number, 4, '.', '');

        return rtrim(rtrim($text, '0'), '.');
    }

    private function date(string $value): ?string
    {
        // Excel stores real dates as days since 30 Dec 1899.
        if (is_numeric($value) && $value > 20000 && $value < 80000) {
            return (new DateTimeImmutable('1899-12-30'))->modify('+'.(int) $value.' days')->format('Y-m-d');
        }
        foreach (self::DATE_FORMATS as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($date !== false && DateTimeImmutable::getLastErrors() === false) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    private function label(string $value): string
    {
        return preg_replace('/[^a-z]/', '', strtolower($value));
    }
}
