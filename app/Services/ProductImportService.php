<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ProductImportService
{
    private const NUMERIC_COLUMNS = [
        'cost_price',
        'price',
        'discount_amount',
        'ojol_price',
        'ojol_discount',
        'wholesale_price',
        'wholesale_discount',
        'tax_rate',
        'service_charge_rate',
        'minimum_stock',
        'maximum_stock',
        'reorder_quantity',
        'safety_stock',
        'lead_time',
    ];

    private const SKIP_COLUMNS = [
        'id',
        'tenant_id',
        'code',
        'category_id',
        'unit_id',
        'supplier_id',
        'brand_id',
        'name',
        'slug',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    public function import(UploadedFile $file, int $tenantId): array
    {
        $spreadsheet = IOFactory::load($file->getRealPath());
        $worksheet = $spreadsheet->getActiveSheet();
        $rows = $worksheet->toArray();

        // Assume first row is header
        $header = array_shift($rows) ?? [];

        // Hoist schema lookup once per import
        $productColumns = Schema::getColumnListing('products');

        // Basic mapping index (case insensitive)
        $mapping = $this->getMapping($header, $productColumns);

        $imported = 0;
        $errors = [];

        foreach ($rows as $index => $row) {
            // Skip empty rows
            if (empty(array_filter($row, fn ($cell) => $cell !== null && $cell !== ''))) {
                continue;
            }

            try {
                DB::transaction(function () use ($row, $mapping, $productColumns, $tenantId, &$imported) {
                    $name = trim((string) ($this->getValue($row, $mapping, 'name') ?? ''));
                    $codeRaw = $this->getValue($row, $mapping, 'code');
                    $code = $this->normalizeCode($codeRaw);

                    if ($name === '') {
                        throw new \Exception('Nama produk wajib diisi');
                    }

                    // Handle Category
                    $categoryName = trim((string) ($this->getValue($row, $mapping, 'category_id') ?: ($this->getValue($row, $mapping, 'category') ?: 'Uncategorized')));
                    $categorySlug = Str::slug($categoryName);
                    $category = Category::firstOrCreate(
                        ['tenant_id' => $tenantId, 'slug' => $categorySlug],
                        ['name' => $categoryName]
                    );

                    // Handle Unit
                    $unitName = trim((string) ($this->getValue($row, $mapping, 'unit_id') ?: ($this->getValue($row, $mapping, 'unit') ?: 'Pcs')));
                    $unit = Unit::firstOrCreate(
                        ['tenant_id' => $tenantId, 'name' => $unitName],
                        ['short_name' => strtolower(substr($unitName, 0, 5)), 'is_active' => true]
                    );

                    // Prepare update data dynamically
                    $updateData = [
                        'category_id' => $category->id,
                        'unit_id' => $unit->id,
                        'name' => $name,
                        'slug' => Str::slug($name).'-'.rand(1000, 9999),
                        'is_active' => true,
                    ];

                    foreach ($productColumns as $col) {
                        if (in_array($col, self::SKIP_COLUMNS, true)) {
                            continue;
                        }

                        $val = $this->getValue($row, $mapping, $col);
                        if ($val === null || $val === '') {
                            continue;
                        }

                        if (in_array($col, self::NUMERIC_COLUMNS, true)) {
                            $val = $this->parseNumericValue($val);
                        } elseif ($col === 'is_active') {
                            $parsedBool = filter_var($val, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                            $val = $parsedBool ?? (bool) $val;
                        } elseif ($col === 'stock_type') {
                            $normalized = strtolower(trim((string) $val));
                            $val = in_array($normalized, ['trackable', 'untrackable'], true) ? $normalized : 'untrackable';
                        } else {
                            $val = is_string($val) ? trim($val) : $val;
                        }

                        $updateData[$col] = $val;
                    }

                    if ($code !== null && $code !== '') {
                        Product::updateOrCreate(
                            ['tenant_id' => $tenantId, 'code' => $code],
                            $updateData
                        );
                    } else {
                        Product::create(array_merge(['tenant_id' => $tenantId], $updateData));
                    }

                    $imported++;
                });
            } catch (\Exception $e) {
                $errors[] = 'Baris '.($index + 2).': '.$e->getMessage();
            }
        }

        return [
            'success_count' => $imported,
            'errors' => $errors,
        ];
    }

    private function normalizeCode(mixed $codeRaw): ?string
    {
        if ($codeRaw === null || $codeRaw === '') {
            return null;
        }

        if (is_float($codeRaw) && floor($codeRaw) === $codeRaw) {
            return (string) (int) $codeRaw;
        }

        $trimmed = trim((string) $codeRaw);

        return $trimmed === '' ? null : $trimmed;
    }

    private function parseNumericValue(mixed $val): float
    {
        if (is_int($val) || is_float($val)) {
            return (float) $val;
        }

        $str = trim(preg_replace('/[^\d.,-]/', '', (string) $val) ?? '');
        if ($str === '' || $str === '-') {
            return 0.0;
        }

        $hasDot = str_contains($str, '.');
        $hasComma = str_contains($str, ',');

        if ($hasDot && $hasComma) {
            if (strrpos($str, ',') > strrpos($str, '.')) {
                // Indonesian format: 1.500.000,50
                $str = str_replace('.', '', $str);
                $str = str_replace(',', '.', $str);
            } else {
                // US format: 1,500,000.50
                $str = str_replace(',', '', $str);
            }
        } elseif ($hasComma) {
            $parts = explode(',', $str);
            if (count($parts) > 2 || (count($parts) === 2 && strlen($parts[1]) === 3)) {
                $str = str_replace(',', '', $str);
            } else {
                $str = str_replace(',', '.', $str);
            }
        } elseif ($hasDot) {
            $parts = explode('.', $str);
            if (count($parts) > 2 || (count($parts) === 2 && strlen($parts[1]) === 3 && $parts[0] !== '0')) {
                $str = str_replace('.', '', $str);
            }
        }

        return (float) $str;
    }

    private function getMapping(array $header, array $productColumns): array
    {
        $map = [];

        // Define aliases for main columns
        $aliases = [
            'code' => ['kode', 'code', 'sku'],
            'name' => ['nama', 'name', 'produk'],
            'category_id' => ['kategori', 'category'],
            'unit_id' => ['satuan', 'unit'],
        ];

        foreach ($header as $index => $label) {
            $label = strtolower(trim((string) $label));

            // Check aliases first
            foreach ($aliases as $key => $aliasList) {
                foreach ($aliasList as $alias) {
                    if ($label === strtolower($alias)) {
                        $map[$key] = $index;

                        continue 2;
                    }
                }
            }

            // Then check direct column names
            foreach ($productColumns as $col) {
                if ($label === strtolower(str_replace('_', ' ', $col)) || $label === strtolower($col)) {
                    $map[$col] = $index;
                    break;
                }
            }
        }

        return $map;
    }

    private function getValue(array $row, array $mapping, string $key)
    {
        return isset($mapping[$key]) ? ($row[$mapping[$key]] ?? null) : null;
    }
}
