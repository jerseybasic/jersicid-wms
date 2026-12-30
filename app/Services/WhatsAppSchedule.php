<?php

namespace App\Services;

use App\Console\Commands\SendLowStockAlert;
use App\Console\Commands\SendShipReminder;
use App\Models\SystemSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

class WhatsAppSchedule
{
    public const JOBS = [
        'daily_report' => 'Laporan kiriman harian',
        'low_stock' => 'Stok menipis',
        'ship_reminder' => 'Pengingat batas kirim',
    ];

    public const LOW_STOCK_TIME = '08:00';

    public const TICK_SECONDS = 30;

    private const LOG_KEY = 'whatsapp_schedule_log';
    private const CRON_SEEN_KEY = 'whatsapp_schedule_cron_seen_at';
    private const LOCK = 'whatsapp-schedule';

    public static function runDue(string $trigger = 'cron', ?Carbon $now = null): array
    {
        if ($trigger === 'cron') {
            SystemSetting::set(self::CRON_SEEN_KEY, now()->toDateTimeString(), 'NOTIFICATION', 'Terakhir cron schedule:run memicu jadwal WhatsApp');
        }

        $lock = Cache::lock(self::LOCK, 120);
        if (!$lock->get()) {
            return [];
        }

        try {
            app()->forgetInstance(SystemSetting::MEMO);
            $now ??= now();
            $results = [];
            foreach (array_keys(self::JOBS) as $job) {
                if (!self::due($job, $now)) {
                    continue;
                }
                try {
                    $results[$job] = self::run($job, $now);
                } catch (\Throwable $e) {
                    report($e);
                    $results[$job] = 'Gagal: ' . $e->getMessage();
                }
                self::record($job, $now, $results[$job], $trigger);
            }

            return $results;
        } finally {
            $lock->release();
        }
    }

    public static function tick(string $trigger): void
    {
        try {
            if (Cache::add('whatsapp-schedule-tick', 1, self::TICK_SECONDS)) {
                self::runDue($trigger);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        OrderAutoComplete::tick($trigger);
    }

    public static function due(string $job, ?Carbon $now = null): bool
    {
        $now ??= now();
        if (self::lastDate($job) === $now->toDateString()) {
            return false;
        }

        return match ($job) {
            'daily_report' => DailyShipmentReport::due($now),
            'low_stock' => WhatsApp::configured() && $now->format('H:i') >= self::LOW_STOCK_TIME,
            'ship_reminder' => WhatsApp::configured()
                && $now->hour >= SendShipReminder::hour($now)
                && $now->hour <= max(SendShipReminder::hour($now), ShipDeadline::cutoffHour($now)),
            default => false,
        };
    }

    public static function time(string $job): string
    {
        return match ($job) {
            'daily_report' => DailyShipmentReport::time() . ' (Sabtu ' . DailyShipmentReport::saturdayTime() . ')',
            'low_stock' => self::LOW_STOCK_TIME,
            'ship_reminder' => sprintf('%02d:00 (Sabtu %02d:00)', SendShipReminder::hour(), max(0, ShipDeadline::saturdayCutoffHour() - 2)),
        };
    }

    private static function run(string $job, Carbon $now): string
    {
        switch ($job) {
            case 'daily_report':
                $error = DailyShipmentReport::queue($now->copy());

                return $error ? 'Gagal: ' . $error : 'Masuk antrean untuk ' . count(DailyShipmentReport::targets()) . ' penerima';
            case 'low_stock':
                $message = SendLowStockAlert::message();
                if ($message === null) {
                    return 'Tidak ada stok menipis, tidak ada yang dikirim';
                }

                return self::sendToMembers($message);
            case 'ship_reminder':
                $message = SendShipReminder::message();
                if ($message === null) {
                    return 'Tidak ada order terlambat atau jatuh tempo hari ini';
                }

                return self::sendToMembers($message);
        }

        return 'Jadwal tidak dikenal';
    }

    private static function sendToMembers(string $message): string
    {
        $error = WhatsApp::send($message);

        return $error ? 'Gagal: ' . $error : 'Masuk antrean untuk ' . count(WhatsApp::recipients()) . ' penerima';
    }

    public static function log(): array
    {
        return json_decode((string) SystemSetting::get(self::LOG_KEY, ''), true) ?: [];
    }

    private static function lastDate(string $job): ?string
    {
        return self::log()[$job]['date'] ?? null;
    }

    private static function record(string $job, Carbon $now, string $result, string $trigger): void
    {
        $log = self::log();
        $log[$job] = ['date' => $now->toDateString(), 'at' => $now->toDateTimeString(), 'result' => $result, 'trigger' => $trigger];
        SystemSetting::set(self::LOG_KEY, json_encode($log), 'NOTIFICATION', 'Hasil terakhir jadwal WhatsApp otomatis');
    }

    public static function cronSeenAt(): ?Carbon
    {
        $seen = SystemSetting::get(self::CRON_SEEN_KEY);

        return $seen ? Carbon::parse($seen) : null;
    }

    public static function overview(): array
    {
        $log = self::log();
        $jobs = [];
        foreach (self::JOBS as $job => $label) {
            $last = $log[$job] ?? null;
            $jobs[] = [
                'label' => $label,
                'time' => self::time($job),
                'last_at' => $last ? Carbon::parse($last['at']) : null,
                'result' => $last['result'] ?? null,
                'trigger' => $last['trigger'] ?? null,
                'failed' => $last && str_starts_with($last['result'], 'Gagal'),
            ];
        }
        $cron = self::cronSeenAt();

        return [
            'jobs' => $jobs,
            'cron_seen_at' => $cron,
            'cron_active' => $cron !== null && $cron->gt(now()->subMinutes(5)),
        ];
    }
}
