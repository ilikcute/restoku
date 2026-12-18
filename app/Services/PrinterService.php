<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Tenant;
use Exception;
use Mike42\Escpos\EscposImage;
use Mike42\Escpos\PrintConnectors\FilePrintConnector;
use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;
use Mike42\Escpos\PrintConnectors\WindowsPrintConnector;
use Mike42\Escpos\Printer;
use Symfony\Component\Process\Process;

class PrinterService
{
    protected $printer;

    protected $connector;

    protected ?string $lastError = null;

    /**
     * Print a receipt for an order
     */
    public function printOrder(Order $order, ?string $additionalFooter = null): bool
    {
        try {
            $order->load(['items.product.category', 'user', 'tenant', 'shift']);
            $this->initialize($order->tenant);

            if (! $this->printer) {
                return false;
            }

            /* Header - Tenant Identity */
            $this->printer->setJustification(Printer::JUSTIFY_CENTER);

            // Logo — Resize ke max width tanpa kanvas (karena semua dicenter)
            $logoPath = null;
            if ($order->tenant->logo) {
                $logoPath = storage_path('app/public/'.$order->tenant->logo);
            }
            if ($logoPath && file_exists($logoPath)) {
                try {
                    $resized = $this->resizeLogoForReceipt($logoPath, 250);
                    $src = $resized ?: $logoPath;
                    $logo = EscposImage::load($src, false);
                    $this->printer->bitImage($logo);
                    if ($resized) {
                        @unlink($resized);
                    }
                } catch (Exception $e) {
                    \Log::warning('Logo print failed: '.$e->getMessage());
                }
            }

            $this->printer->selectPrintMode(Printer::MODE_DOUBLE_HEIGHT);
            $this->printer->setEmphasis(true);
            $this->printer->text(str_pad(mb_substr($order->tenant->name, 0, 32), 32, ' ', STR_PAD_BOTH)."\n");
            $this->printer->selectPrintMode();
            $this->printer->setEmphasis(false);

            $this->printer->text("\n"); // Tambahan spasi antara Nama Resto dan Alamat

            if ($order->tenant->address) {
                $this->printer->text(str_pad(mb_substr($order->tenant->address, 0, 32), 32, ' ', STR_PAD_BOTH)."\n");
            }
            if ($order->tenant->phone) {
                $this->printer->text(str_pad(mb_substr($order->tenant->phone, 0, 32), 32, ' ', STR_PAD_BOTH)."\n");
            }
            $this->printer->text("--------------------------------\n");

            /* Transaction Identity Section — tiap field di baris terpisah, ditarik ke 32 char */
            $this->printer->text(str_pad(str_pad('Bill No', 9).': '.$order->order_number, 32, ' ', STR_PAD_RIGHT)."\n");
            $this->printer->text(str_pad(str_pad('Name', 9).': '.($order->customer_name ?? '-'), 32, ' ', STR_PAD_RIGHT)."\n");
            $this->printer->text(str_pad(str_pad('Date', 9).': '.$order->created_at->format('d/m/Y'), 32, ' ', STR_PAD_RIGHT)."\n");
            $this->printer->text(str_pad(str_pad('Shift', 9).': '.($order->shift->name ?? ($order->shift_id ? 'Shift #'.$order->shift_id : 'NIGHT')), 32, ' ', STR_PAD_RIGHT)."\n");
            $this->printer->text(str_pad(str_pad('Table', 9).': '.($order->table_number ?? '-'), 32, ' ', STR_PAD_RIGHT)."\n");
            $this->printer->text(str_pad(str_pad('Cashier', 9).': '.($order->user->name ?? 'User'), 32, ' ', STR_PAD_RIGHT)."\n");

            $this->printer->text("--------------------------------\n");

            /* Table Header */
            // QTY (3) + spasi (1) + NAMA PRODUK (18) + spasi (1) + TOTAL (9) = 32 karakter
            $this->printer->text("QTY NAMA PRODUK            TOTAL\n");
            $this->printer->text("--------------------------------\n");

            /* Items Grouped by Category */
            $itemsByCategory = $order->items->groupBy(function ($item) {
                return strtoupper($item->product->category->name ?? 'OTH');
            });

            foreach ($itemsByCategory as $categoryName => $items) {
                $this->printer->text(str_pad($categoryName, 32, ' ', STR_PAD_RIGHT)."\n");
                $categorySubtotal = 0;

                foreach ($items as $item) {
                    $qty = str_pad($item->quantity, 3, ' ', STR_PAD_RIGHT);
                    $name = mb_substr($item->product_name, 0, 18); // 18 karakter max
                    $namePad = str_pad($name, 18, ' ', STR_PAD_RIGHT);
                    $grossTotal = $item->price * $item->quantity;
                    $total = number_format($grossTotal, 0, ',', '.');
                    $totalPad = str_pad($total, 9, ' ', STR_PAD_LEFT);

                    // Gabungan pastikan pas 32 karakter
                    $line = $qty.' '.$namePad.' '.$totalPad;
                    $this->printer->text($line."\n");

                    // Tampilkan potongan jika ada
                    if ($item->discount_amount > 0) {
                        $this->printer->text(str_pad('     (Potongan: -'.number_format($item->discount_amount, 0, ',', '.').')', 32, ' ', STR_PAD_RIGHT)."\n");
                    }

                    // Tampilkan notes jika ada
                    if ($item->notes) {
                        $this->printer->text(str_pad("     *{$item->notes}", 32, ' ', STR_PAD_RIGHT)."\n");
                    }

                    $categorySubtotal += ($item->subtotal - ($item->return_amount ?? 0));
                }

                // Category Total line
                $catTotalLabel = '     TOTAL '.$categoryName;
                $catTotalValue = number_format($categorySubtotal, 0, ',', '.');
                $this->printer->text($this->formatTwoColumns($catTotalLabel, $catTotalValue, 32)."\n");
                $this->printer->text("--------------------------------\n");
            }

            /* Footer Summary */
            $this->printer->text($this->formatTwoColumns('SUB TOTAL (GROSS)', number_format($order->subtotal, 0, ',', '.'), 32)."\n");
            if ($order->discount_amount > 0) {
                $this->printer->text($this->formatTwoColumns('TOTAL DISKON', '-'.number_format($order->discount_amount, 0, ',', '.'), 32)."\n");
            }
            $this->printer->text($this->formatTwoColumns('SERVICE', number_format($order->service_charge, 0, ',', '.'), 32)."\n");
            $this->printer->text($this->formatTwoColumns('TAX', number_format($order->tax_amount, 0, ',', '.'), 32)."\n");
            $this->printer->text($this->formatTwoColumns('ROUNDING', number_format($order->rounding, 0, ',', '.'), 32)."\n");

            $this->printer->text("\n");
            $this->printer->selectPrintMode(Printer::MODE_DOUBLE_HEIGHT);
            $this->printer->setEmphasis(true);
            $this->printer->text(str_pad('GRAND TOTAL', 32, ' ', STR_PAD_BOTH)."\n");
            $this->printer->text(str_pad(number_format($order->total_amount, 0, ',', '.'), 32, ' ', STR_PAD_BOTH)."\n");
            $this->printer->setEmphasis(false);
            $this->printer->selectPrintMode();

            $this->printer->text("--------------------------------\n");
            $this->printer->text($this->formatTwoColumns('Total Paid', number_format($order->paid_amount, 0, ',', '.'), 32)."\n");
            $this->printer->text($this->formatTwoColumns('Change', number_format($order->change_amount, 0, ',', '.'), 32)."\n");

            /* Footer Message */
            $this->printer->text("\n");

            if ($order->tenant->footer_text) {
                $this->printer->text(str_pad(mb_substr($order->tenant->footer_text, 0, 32), 32, ' ', STR_PAD_BOTH)."\n");
            } else {
                $this->printer->text(str_pad('Terima Kasih!', 32, ' ', STR_PAD_BOTH)."\n");
                $this->printer->text(str_pad('Selamat Menikmati Hidangan Kami', 32, ' ', STR_PAD_BOTH)."\n");
            }

            if ($additionalFooter) {
                $this->printer->text(str_pad(mb_substr($additionalFooter, 0, 32), 32, ' ', STR_PAD_BOTH)."\n");
            }

            $this->printer->text("\n\n");

            /* Cut and close */
            $this->printer->cut();
            $this->printer->close();

            return true;
        } catch (Exception $e) {
            \Log::error('Printing failed: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Print a kitchen receipt for an order
     */
    public function printKitchenReceipt(Order $order): bool
    {
        try {
            $order->load(['items', 'tenant']);
            // Gunakan printer dapur jika dikonfigurasi, fallback ke printer utama
            $this->initializeKitchen($order->tenant);
            if (! $this->printer) {
                return false;
            }

            $this->printer->setJustification(Printer::JUSTIFY_CENTER);
            $this->printer->selectPrintMode(Printer::MODE_DOUBLE_WIDTH | Printer::MODE_DOUBLE_HEIGHT);
            $this->printer->text("DAPUR / KITCHEN\n");
            $this->printer->selectPrintMode();
            $this->printer->text("--------------------------------\n");

            $this->printer->setJustification(Printer::JUSTIFY_LEFT);
            $this->printer->text('No: '.$order->order_number."\n");
            $this->printer->text('Meja: '.($order->table_number ?? '-')."\n");
            $this->printer->text('Waktu: '.$order->created_at->format('H:i:s')."\n");
            $this->printer->text("--------------------------------\n");

            /* Items List for Kitchen */
            foreach ($order->items as $item) {
                // Large font for Quantity and Name
                $this->printer->selectPrintMode(Printer::MODE_DOUBLE_WIDTH);
                $this->printer->text($item->quantity.' x '.$item->product_name."\n");
                $this->printer->selectPrintMode();

                // Show notes if any
                if ($item->notes) {
                    $this->printer->setEmphasis(true);
                    $this->printer->text('   NOTE: '.$item->notes."\n");
                    $this->printer->setEmphasis(false);
                }
                $this->printer->text("\n");
            }

            $this->printer->text("--------------------------------\n");
            $this->printer->cut();
            $this->printer->close();

            return true;
        } catch (Exception $e) {
            \Log::error('Kitchen printing failed: '.$e->getMessage());

            return false;
        }
    }

    public function printTestPage(Tenant $tenant, ?string $userName = null): bool
    {
        try {
            $this->lastError = null;
            $settings = $this->resolvePrinterSettings($tenant);
            $this->initialize($tenant);

            if (! $this->printer) {
                $this->lastError ??= 'Printer tidak dapat diinisialisasi.';

                return false;
            }

            $this->printer->setJustification(Printer::JUSTIFY_CENTER);
            $this->printer->selectPrintMode(Printer::MODE_DOUBLE_WIDTH);
            $this->printer->text("TEST PRINTER\n");
            $this->printer->selectPrintMode();
            $this->printer->text(($tenant->name ?? 'Restoku')."\n");
            $this->printer->text("--------------------------------\n");
            $this->printer->setJustification(Printer::JUSTIFY_LEFT);
            $this->printer->text('Tipe    : '.$settings['connection_type']."\n");
            $this->printer->text('Alamat  : '.$settings['address']."\n");

            if ($settings['connection_type'] === 'network') {
                $this->printer->text('Port    : '.$settings['port']."\n");
            }

            $this->printer->text('Waktu   : '.now()->format('d/m/Y H:i:s')."\n");
            $this->printer->text('User    : '.($userName ?: 'System')."\n");
            $this->printer->text("--------------------------------\n");
            $this->printer->setJustification(Printer::JUSTIFY_CENTER);
            $this->printer->text("Jika struk ini keluar,\nkonfigurasi printer sudah benar.\n\n");
            $this->printer->cut();
            $this->printer->close();

            return true;
        } catch (Exception $e) {
            $this->lastError = $this->formatPrinterExceptionMessage($e);
            \Log::error('Test printing failed: '.$e->getMessage());

            return false;
        }
    }

    public function printKitchenTestPage(Tenant $tenant, ?string $userName = null): bool
    {
        try {
            $this->lastError = null;
            $this->initializeKitchen($tenant);

            if (! $this->printer) {
                $this->lastError ??= 'Printer dapur tidak dapat diinisialisasi.';

                return false;
            }

            $this->printer->setJustification(Printer::JUSTIFY_CENTER);
            $this->printer->selectPrintMode(Printer::MODE_DOUBLE_WIDTH | Printer::MODE_DOUBLE_HEIGHT);
            $this->printer->text("TEST PRINTER DAPUR\n");
            $this->printer->selectPrintMode();
            $this->printer->text("--------------------------------\n");
            $this->printer->setJustification(Printer::JUSTIFY_LEFT);
            $this->printer->text('No: TEST-'.now()->format('His')."\n");
            $this->printer->text('Meja: 01'."\n");
            $this->printer->text('Waktu: '.now()->format('H:i:s')."\n");
            $this->printer->text("--------------------------------\n");

            $this->printer->selectPrintMode(Printer::MODE_DOUBLE_WIDTH);
            $this->printer->text("1 x Nasi Goreng Special\n");
            $this->printer->text("2 x Ayam Goreng\n");
            $this->printer->selectPrintMode();

            $this->printer->text("\n");
            $this->printer->text("--------------------------------\n");
            $this->printer->setJustification(Printer::JUSTIFY_CENTER);
            $this->printer->text("Jika struk ini keluar,\nprinter dapur sudah benar.\n");
            $this->printer->text('User: '.($userName ?: 'System')."\n\n");

            $this->printer->cut();
            $this->printer->close();

            return true;
        } catch (Exception $e) {
            $this->lastError = $this->formatPrinterExceptionMessage($e);
            \Log::error('Kitchen test printing failed: '.$e->getMessage());

            return false;
        }
    }

    public static function validatePrinterAddress(string $connectionType, string $address): ?string
    {
        $address = trim($address);

        if ($address === '') {
            return 'Alamat printer wajib diisi.';
        }

        if ($connectionType === 'file') {
            if (! preg_match('/^(\/dev\/usb\/lp\d+|LPT[1-9]|COM[1-9])$/', $address)) {
                return 'Alamat printer file hanya mengizinkan device printer standar (/dev/usb/lp*, LPT1-9, COM1-9).';
            }

            return null;
        }

        if ($connectionType === 'network') {
            if (preg_match('/[\s\/\\\\:@]/', $address)) {
                return 'Alamat printer jaringan harus berupa IP atau hostname tanpa path atau skema.';
            }

            $lower = strtolower($address);
            if ($lower === 'localhost' || str_ends_with($lower, '.localhost') || $lower === 'metadata.google.internal') {
                return 'Alamat printer jaringan tidak boleh mengarah ke loopback atau metadata host.';
            }

            $ip = filter_var($address, FILTER_VALIDATE_IP) ? $address : null;

            if ($ip !== null && self::isBlockedPrinterIp($ip)) {
                return 'Alamat IP printer jaringan tidak diizinkan (loopback, link-local, atau unspecified).';
            }

            if ($ip === null && ! preg_match('/^[a-zA-Z0-9.-]+$/', $address)) {
                return 'Format alamat printer jaringan tidak valid.';
            }

            return null;
        }

        if ($connectionType === 'windows') {
            if (str_contains($address, '..') || preg_match('/[\r\n\0;|&`]/', $address)) {
                return 'Nama printer Windows mengandung karakter yang tidak diizinkan.';
            }

            return null;
        }

        return "Tipe koneksi printer tidak didukung: {$connectionType}.";
    }

    protected static function isBlockedPrinterIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $long = ip2long($ip);

            // Block 0.0.0.0/8, 127.0.0.0/8 (loopback), 169.254.0.0/16 (link-local / cloud metadata)
            if (($long & 0xFF000000) === 0x00000000) {
                return true;
            }
            if (($long & 0xFF000000) === 0x7F000000) {
                return true;
            }
            if (($long & 0xFFFF0000) === 0xA9FE0000) {
                return true;
            }

            return false;
        }

        $packed = @inet_pton($ip);
        if ($packed === false) {
            return true;
        }

        // Block IPv6 loopback (::1), unspecified (::), link-local (fe80::/10)
        $unpacked = bin2hex($packed);
        if ($unpacked === str_repeat('0', 32) || $unpacked === str_repeat('0', 31).'1') {
            return true;
        }
        $firstTwoBytes = hexdec(substr($unpacked, 0, 4));
        if (($firstTwoBytes & 0xFFC0) === 0xFE80) {
            return true;
        }

        return false;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    public function scanWindowsReadyPrinters(): array
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return [];
        }

        $scripts = [
            <<<'POWERSHELL'
$printers = Get-CimInstance Win32_Printer | Where-Object {
    $_.Name -and
    -not $_.WorkOffline -and
    ($_.PrinterStatus -eq 3 -or $_.PrinterStatus -eq 0 -or $_.ExtendedPrinterStatus -eq 2 -or $_.ExtendedPrinterStatus -eq 3)
} | Select-Object Name, PortName, DriverName, PrinterStatus, WorkOffline, Default
$printers | ConvertTo-Json -Depth 3 -Compress
POWERSHELL,
            <<<'POWERSHELL'
$printers = Get-Printer | Where-Object {
    $_.Name -and
    -not $_.WorkOffline -and
    ($_.PrinterStatus -eq 'Normal' -or $_.PrinterStatus -eq 'Idle' -or $_.PrinterStatus -eq 3)
} | Select-Object Name, PortName, DriverName, PrinterStatus, WorkOffline
$printers | ConvertTo-Json -Depth 3 -Compress
POWERSHELL,
        ];

        foreach ($scripts as $script) {
            $printers = $this->runPrinterScanScript($script);
            if ($printers !== []) {
                return $printers;
            }
        }

        return $this->scanWindowsPrintersFromRegistry();
    }

    /**
     * Resize logo image to max width for receipt printing.
     * Returns path to resized temp file, or null if GD not available / resize fails.
     */
    protected function resizeLogoForReceipt(string $sourcePath, int $maxWidth = 300): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null; // GD not installed
        }

        try {
            $imageData = file_get_contents($sourcePath);
            $src = imagecreatefromstring($imageData);
            if (! $src) {
                return null;
            }

            $srcW = imagesx($src);
            $srcH = imagesy($src);

            $ratio = $maxWidth / $srcW;
            $newW = $maxWidth;
            $newH = (int) ($srcH * $ratio);

            $dst = imagecreatetruecolor($newW, $newH);

            // Isi dengan background putih agar tidak hitam jika transparan
            $white = imagecolorallocate($dst, 255, 255, 255);
            imagefill($dst, 0, 0, $white);

            imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $srcW, $srcH);

            $tmpPath = sys_get_temp_dir().'/receipt_logo_'.uniqid().'.png';
            imagepng($dst, $tmpPath);
            imagedestroy($src);
            imagedestroy($dst);

            return $tmpPath;
        } catch (Exception $e) {
            \Log::warning('Logo resize failed: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Initialize kitchen printer.
     * Uses kitchen_printer_* settings if configured, otherwise falls back to main printer.
     */
    protected function initializeKitchen(?Tenant $tenant = null): void
    {
        $this->lastError = null;

        // Check if a separate kitchen printer is configured
        $kitchenAddress = $tenant->kitchen_printer_address ?? null;

        if (! $kitchenAddress) {
            // No separate kitchen printer — use main printer
            $this->initialize($tenant);

            return;
        }

        $connectionType = $tenant->kitchen_printer_connection_type ?? 'windows';
        $port = (int) ($tenant->kitchen_printer_port ?? 9100);

        try {
            $this->assertSafePrinterTarget($connectionType, $kitchenAddress);

            switch ($connectionType) {
                case 'network':
                    $this->connector = new NetworkPrintConnector($kitchenAddress, $port);
                    break;
                case 'windows':
                    $this->connector = new WindowsPrintConnector($kitchenAddress);
                    break;
                case 'file':
                    $this->connector = new FilePrintConnector($kitchenAddress);
                    break;
                default:
                    throw new Exception("Unsupported kitchen printer type: $connectionType");
            }

            $this->printer = new Printer($this->connector);
        } catch (Exception $e) {
            $this->lastError = $this->formatPrinterExceptionMessage($e);
            \Log::error('Kitchen printer initialization failed: '.$e->getMessage());
            // Fallback ke printer utama
            $this->initialize($tenant);
        }
    }

    /**
     * Initialize printer connector and printer instance
     */
    protected function initialize(?Tenant $tenant = null): void
    {
        $this->lastError = null;
        $settings = $this->resolvePrinterSettings($tenant);
        $connectionType = $settings['connection_type'];
        $address = $settings['address'];

        try {
            $this->assertSafePrinterTarget($connectionType, $address);

            switch ($connectionType) {
                case 'network':
                    $this->connector = new NetworkPrintConnector($address, $settings['port']);
                    break;
                case 'windows':
                    $this->connector = new WindowsPrintConnector($address);
                    break;
                case 'file':
                    $this->connector = new FilePrintConnector($address);
                    break;
                default:
                    throw new Exception("Unsupported printer connection type: $connectionType");
            }

            $this->printer = new Printer($this->connector);
        } catch (Exception $e) {
            $this->lastError = $this->formatPrinterExceptionMessage($e);
            \Log::error('Printer initialization failed: '.$e->getMessage());
            $this->printer = null;
        }
    }

    protected function resolvePrinterSettings(?Tenant $tenant = null): array
    {
        $defaults = [
            'connection_type' => config('printer.connection_type', 'windows'),
            'address' => config('printer.address', 'POS-80'),
            'port' => (int) config('printer.port', 9100),
        ];

        if (! $tenant || ($tenant->printer_use_default ?? true)) {
            return $defaults;
        }

        return [
            'connection_type' => $tenant->printer_connection_type ?: $defaults['connection_type'],
            'address' => $tenant->printer_address ?: $defaults['address'],
            'port' => (int) ($tenant->printer_port ?: $defaults['port']),
        ];
    }

    protected function runPrinterScanScript(string $script): array
    {
        $process = new Process([
            'powershell.exe',
            '-NoProfile',
            '-NonInteractive',
            '-ExecutionPolicy',
            'Bypass',
            '-Command',
            $script,
        ]);

        $process->setTimeout(10);
        $process->run();

        if (! $process->isSuccessful()) {
            \Log::warning('Printer scan failed: '.$process->getErrorOutput());

            return [];
        }

        $output = trim($process->getOutput());
        if ($output === '' || $output === 'null') {
            return [];
        }

        $decoded = json_decode($output, true);
        if (! is_array($decoded)) {
            return [];
        }

        if (isset($decoded['Name'])) {
            $decoded = [$decoded];
        }

        return collect($decoded)
            ->filter(fn ($printer) => is_array($printer) && ! empty($printer['Name']))
            ->map(fn ($printer) => [
                'name' => $printer['Name'],
                'share_name' => $printer['ShareName'] ?? null,
                'is_shared' => ! empty($printer['ShareName']) || (bool) ($printer['Shared'] ?? false),
                'port_name' => $printer['PortName'] ?? null,
                'driver_name' => $printer['DriverName'] ?? null,
                'status' => $printer['PrinterStatus'] ?? null,
                'work_offline' => (bool) ($printer['WorkOffline'] ?? false),
                'is_default' => (bool) ($printer['Default'] ?? false),
            ])
            ->values()
            ->all();
    }

    protected function scanWindowsPrintersFromRegistry(): array
    {
        $regPath = getenv('SystemRoot')
            ? getenv('SystemRoot').'\System32\reg.exe'
            : 'C:\Windows\System32\reg.exe';

        $process = new Process([
            file_exists($regPath) ? $regPath : 'reg.exe',
            'query',
            'HKLM\SOFTWARE\Microsoft\Windows NT\CurrentVersion\Print\Printers',
            '/s',
        ]);

        $process->setTimeout(10);
        $process->run();

        if (! $process->isSuccessful()) {
            \Log::warning('Printer registry scan failed: '.$process->getErrorOutput());

            return [];
        }

        $printers = [];
        $currentName = null;

        foreach (preg_split('/\R/', $process->getOutput()) as $line) {
            $line = rtrim($line);

            if (preg_match('/^HKEY_LOCAL_MACHINE\\\\SOFTWARE\\\\Microsoft\\\\Windows NT\\\\CurrentVersion\\\\Print\\\\Printers\\\\([^\\\\]+)$/', $line, $matches)) {
                $currentName = $matches[1];
                $printers[$currentName] = [
                    'name' => $currentName,
                    'share_name' => null,
                    'is_shared' => false,
                    'port_name' => null,
                    'driver_name' => null,
                    'status' => null,
                    'work_offline' => false,
                    'is_default' => false,
                ];

                continue;
            }

            if (! $currentName || ! isset($printers[$currentName])) {
                continue;
            }

            if (preg_match('/^\s+Share Name\s+REG_SZ\s*(.*)$/', $line, $matches)) {
                $shareName = trim($matches[1]);
                $printers[$currentName]['share_name'] = $shareName !== '' ? $shareName : null;
                $printers[$currentName]['is_shared'] = $shareName !== '';
            }

            if (preg_match('/^\s+Port\s+REG_SZ\s*(.*)$/', $line, $matches)) {
                $printers[$currentName]['port_name'] = trim($matches[1]) ?: null;
            }

            if (preg_match('/^\s+Printer Driver\s+REG_SZ\s*(.*)$/', $line, $matches)) {
                $printers[$currentName]['driver_name'] = trim($matches[1]) ?: null;
            }
        }

        return array_values($printers);
    }

    protected function assertSafePrinterTarget(string $connectionType, string $address): void
    {
        $error = self::validatePrinterAddress($connectionType, $address);
        if ($error !== null) {
            throw new Exception($error);
        }

        if ($connectionType === 'network' && ! filter_var($address, FILTER_VALIDATE_IP)) {
            $resolved = gethostbyname($address);
            if ($resolved !== $address && filter_var($resolved, FILTER_VALIDATE_IP) && self::isBlockedPrinterIp($resolved)) {
                throw new Exception('Hostname printer mengarah ke alamat IP yang tidak diizinkan.');
            }
        }
    }

    protected function formatPrinterExceptionMessage(Exception $e): string
    {
        $message = $e->getMessage();

        if (str_contains($message, 'Failed to open stream') && preg_match('/copy\(([^)]+)\)/', $message, $matches)) {
            return 'Windows tidak dapat mengakses printer '.$matches[1].'. Pastikan printer di-share, permission share mengizinkan user yang menjalankan PHP untuk Print, dan alamat memakai Share Name.';
        }

        return $message;
    }

    /**
     * Format text into two columns
     */
    protected function formatTwoColumns(string $left, string $right, int $width): string
    {
        $leftWidth = $width - strlen($right);

        return str_pad($left, $leftWidth).$right;
    }
}
