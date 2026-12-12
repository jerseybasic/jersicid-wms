<?php

namespace App\Services;

use App\Models\Order;
use App\Models\SystemSetting;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Batas kirim order. Order yang masuk sebelum jam potong (Senin–Jumat 17.00, Sabtu 15.00) harus dikirim hari itu,
 * sesudahnya hari kirim berikutnya (Minggu libur kecuali diaktifkan); ditambah jumlah hari tenggang dari Pengaturan.
 */
class ShipDeadline
{
    public const LATE = 'late';
    public const TODAY = 'today';
    public const TOMORROW = 'tomorrow';
    public const LATER = 'later';

    /** Status order yang masih harus dikirim */
    public const OPEN_STATUSES = ['PENDING', 'CONFIRMED', 'PICKING', 'PACKING', 'READY_TO_SHIP'];

    /** Jam potong bawaan: Senin–Jumat 17.00, Sabtu 15.00 */
    public const DEFAULT_CUTOFF_HOUR = 17;
    public const DEFAULT_SATURDAY_CUTOFF_HOUR = 15;

    /** Nama bulan Indonesia (lengkap dan singkat) → nomor bulan */
    private const MONTHS = [
        'januari' => 1, 'jan' => 1, 'februari' => 2, 'feb' => 2, 'maret' => 3, 'mar' => 3,
        'april' => 4, 'apr' => 4, 'mei' => 5, 'juni' => 6, 'jun' => 6, 'juli' => 7, 'jul' => 7,
        'agustus' => 8, 'agu' => 8, 'agt' => 8, 'ags' => 8, 'september' => 9, 'sep' => 9, 'sept' => 9,
        'oktober' => 10, 'okt' => 10, 'november' => 11, 'nov' => 11, 'nop' => 11, 'desember' => 12, 'des' => 12,
    ];

    /**
     * Jam potong untuk hari itu: Sabtu memakai jam potong Sabtu, hari lain jam potong biasa.
     * Tanpa tanggal: jam potong Senin–Jumat.
     */
    public static function cutoffHour(?CarbonInterface $day = null): int
    {
        if ($day && $day->copy()->setTimezone(config('app.timezone'))->isSaturday()) {
            return min(23, max(0, (int) SystemSetting::get('ship_cutoff_hour_saturday', self::DEFAULT_SATURDAY_CUTOFF_HOUR)));
        }

        return min(23, max(0, (int) SystemSetting::get('ship_cutoff_hour', self::DEFAULT_CUTOFF_HOUR)));
    }

    public static function saturdayCutoffHour(): int
    {
        return self::cutoffHour(Carbon::parse('next saturday', config('app.timezone')));
    }

    public static function graceDays(): int
    {
        return min(14, max(0, (int) SystemSetting::get('ship_grace_days', 0)));
    }

    /** Gudang mengirim di hari Minggu? Bawaan tidak: order Sabtu sore dan Minggu jatuh tempo Senin. */
    public static function shipsOnSunday(): bool
    {
        return SystemSetting::get('ship_on_sunday', '0') === '1';
    }

    public static function isShipDay(CarbonInterface $day): bool
    {
        return !$day->isSunday() || self::shipsOnSunday();
    }

    /**
     * Batas kirim (akhir hari) untuk order yang masuk/dibayar pada waktu ini:
     * sebelum jam potong hari itu → hari itu, sesudahnya → hari kirim berikutnya.
     * Hari Minggu dilewati jika gudang tidak kirim di hari Minggu; tambahan hari juga dihitung per hari kirim.
     */
    public static function forOrderedAt(CarbonInterface $orderedAt): Carbon
    {
        $local = Carbon::instance($orderedAt)->setTimezone(config('app.timezone'));
        $day = $local->copy()->startOfDay();
        if (!self::isShipDay($day) || $local->hour >= self::cutoffHour($local)) {
            $day = self::nextShipDay($day);
        }
        for ($i = self::graceDays(); $i > 0; $i--) {
            $day = self::nextShipDay($day);
        }

        return $day->endOfDay();
    }

    private static function nextShipDay(Carbon $day): Carbon
    {
        do {
            $day = $day->copy()->addDay();
        } while (!self::isShipDay($day));

        return $day;
    }

    /** Batas kirim order: kolom ship_by, atau dihitung dari waktu order dibuat */
    public static function of(Order $order): Carbon
    {
        return $order->ship_by ? Carbon::instance($order->ship_by) : self::forOrderedAt($order->created_at ?? now());
    }

    /** late / today / tomorrow / later */
    public static function status(Order $order): string
    {
        $deadline = self::of($order);

        return match (true) {
            $deadline->isPast() => self::LATE,
            $deadline->isToday() => self::TODAY,
            $deadline->isTomorrow() => self::TOMORROW,
            default => self::LATER,
        };
    }

    /**
     * Waktu dari file marketplace dalam zona waktu gudang (WIB). Format yang dikenali:
     *  - ekspor BigSeller "19 Okt 2026 00:34" (nama bulan Indonesia, lengkap atau singkat, boleh diawali nama hari);
     *  - "19/10/2026 00:34", "19-10-2026 00.34" (selalu dibaca tanggal/bulan/tahun, bukan format Amerika);
     *  - "2026-10-19 00:34:00";
     *  - angka tanggal Excel (file yang sudah dibuka lalu disimpan ulang di Excel).
     * Mengembalikan null jika tidak terbaca, supaya tidak diam-diam memakai tanggal yang salah.
     */
    public static function parse(mixed $value): ?Carbon
    {
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->shiftTimezone(config('app.timezone'));
        }
        $text = trim((string) $value);
        if ($text === '' || $text === '--') {
            return null;
        }

        try {
            if (is_numeric($text)) {
                $serial = (float) $text;
                // Angka tanggal Excel yang masuk akal (tahun 2000–2100); angka lain bukan tanggal
                return $serial > 36526 && $serial < 73051
                    ? Carbon::instance(ExcelDate::excelToDateTimeObject($serial, config('app.timezone')))
                    : null;
            }

            $text = strtolower(preg_replace('/\s+/', ' ', $text));
            // Buang nama hari di depan: "Sen, 19 Okt 2026" / "Senin 19/10/2026"
            $text = preg_replace('/^[a-z]+,?\s+(?=\d)/', '', $text);
            $time = '(?:[ t,]+(\d{1,2})[:.](\d{2})(?:[:.](\d{2}))?)?\s*(?:wib)?$';

            if (preg_match('/^(\d{1,2})[ -]([a-z]+)\.?[ -](\d{4})' . $time . '/', $text, $m)) {
                $month = self::MONTHS[$m[2]] ?? (date_parse($m[2] . ' 1 2000')['month'] ?: null);
                [$year, $day] = [(int) $m[3], (int) $m[1]];
            } elseif (preg_match('/^(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4})' . $time . '/', $text, $m)) {
                [$day, $month, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            } elseif (preg_match('/^(\d{4})[\/.-](\d{1,2})[\/.-](\d{1,2})' . $time . '/', $text, $m)) {
                [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            } else {
                return null;
            }
            [$hour, $minute, $second] = [(int) ($m[4] ?? 0), (int) ($m[5] ?? 0), (int) ($m[6] ?? 0)];
            if (!$month || !checkdate((int) $month, $day, $year) || $hour > 23 || $minute > 59 || $second > 59) {
                return null;
            }

            return Carbon::create($year, (int) $month, $day, $hour, $minute, $second, config('app.timezone'));
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Hitung ulang batas kirim order dari import BigSeller yang belum dikirim, dari waktu pesanan
     * dibayar/dibuat yang tercatat di catatan order ("Dibayar: ..." / "Dipesan: ...").
     * Dipakai setelah aturan jam potong berubah atau untuk memperbaiki batas kirim yang terlanjur meleset.
     *
     * @return array{checked: int, changed: int, skipped: int}
     */
    public static function recalculateImported(bool $dryRun = false): array
    {
        $result = ['checked' => 0, 'changed' => 0, 'skipped' => 0];
        Order::whereIn('status', self::OPEN_STATUSES)->where('notes', 'like', 'Import BigSeller%')
            ->select(['id', 'notes', 'ship_by'])->chunkById(200, function ($orders) use (&$result, $dryRun) {
                foreach ($orders as $order) {
                    $result['checked']++;
                    $from = null;
                    foreach (['Dibayar', 'Dipesan'] as $label) {
                        if (preg_match('/^' . $label . ': (.+)$/m', (string) $order->notes, $m) && $from = self::parse(trim($m[1]))) {
                            break;
                        }
                    }
                    if (!$from) {
                        $result['skipped']++;
                        continue;
                    }
                    $deadline = self::forOrderedAt($from);
                    if ($order->ship_by && $order->ship_by->equalTo($deadline)) {
                        continue;
                    }
                    $result['changed']++;
                    if (!$dryRun) {
                        Order::whereKey($order->id)->update(['ship_by' => $deadline]);
                    }
                }
            });

        return $result;
    }
}
