<?php

namespace App\Services\Snapshots;

use App\Models\SnapshotSchedule;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Throwable;

class SnapshotScheduler
{
    public function __construct(private readonly SnapshotManager $manager) {}

    /**
     * Run every household schedule that is due. Returns a small report for
     * the console command.
     *
     * @return array<int, array{household: int, status: string, snapshot?: string, error?: string}>
     */
    public function run(): array
    {
        $results = [];

        SnapshotSchedule::query()
            ->where('enabled', true)
            ->with('household')
            ->get()
            ->each(function (SnapshotSchedule $schedule) use (&$results) {
                $household = $schedule->household;

                if ($household === null) {
                    return;
                }

                $now = CarbonImmutable::now($household->timezone);

                if ($schedule->next_run_at === null) {
                    $schedule->update(['next_run_at' => $this->nextRunAt($schedule, $now)]);

                    return;
                }

                if ($schedule->next_run_at->greaterThan(CarbonImmutable::now())) {
                    return;
                }

                try {
                    $snapshot = $this->manager->create(
                        $household,
                        'scheduled',
                        null,
                        'Scheduled snapshot',
                    );

                    $schedule->update([
                        'last_run_at' => $now,
                        'next_run_at' => $this->nextRunAt($schedule, $now),
                        'last_result' => 'success',
                        'consecutive_failures' => 0,
                    ]);

                    $results[] = [
                        'household' => $household->id,
                        'status' => 'completed',
                        'snapshot' => $snapshot->public_id,
                    ];
                } catch (Throwable $exception) {
                    report($exception);

                    $schedule->update([
                        'last_run_at' => $now,
                        'next_run_at' => $this->nextRunAt($schedule, $now),
                        'last_result' => 'failed',
                        'consecutive_failures' => $schedule->consecutive_failures + 1,
                    ]);

                    $results[] = [
                        'household' => $household->id,
                        'status' => 'failed',
                        'error' => $exception->getMessage(),
                    ];
                }
            });

        return $results;
    }

    /**
     * The next occurrence of this schedule, in the household timezone,
     * returned as a UTC instant for storage.
     */
    public function nextRunAt(SnapshotSchedule $schedule, ?CarbonInterface $now = null): CarbonImmutable
    {
        $household = $schedule->household;
        $timezone = $household !== null
            ? $household->timezone
            : (string) config('app.timezone', 'UTC');
        $now = $now !== null
            ? CarbonImmutable::instance($now)->setTimezone($timezone)
            : CarbonImmutable::now($timezone);

        [$hour, $minute] = $this->parseTime($schedule->run_at);

        $candidate = $now->setTime($hour, $minute, 0);

        if ($schedule->frequency === 'weekly') {
            $weekday = min(max($schedule->weekday ?: 1, 1), 7);
            $candidate = $now->startOfWeek(CarbonInterface::MONDAY)
                ->addDays($weekday - 1)
                ->setTime($hour, $minute, 0);

            while ($candidate->lessThanOrEqualTo($now)) {
                $candidate = $candidate->addWeek();
            }

            return $candidate->utc();
        }

        if ($schedule->frequency === 'monthly') {
            $day = min(max($schedule->day_of_month ?: 1, 1), 28);
            $candidate = $now->setDay(min($day, $now->daysInMonth))->setTime($hour, $minute, 0);

            if ($candidate->lessThanOrEqualTo($now)) {
                $next = $now->addMonthNoOverflow();
                $candidate = $next->setDay(min($day, $next->daysInMonth))->setTime($hour, $minute, 0);
            }

            return $candidate->utc();
        }

        while ($candidate->lessThanOrEqualTo($now)) {
            $candidate = $candidate->addDay();
        }

        return $candidate->utc();
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function parseTime(string $value): array
    {
        if (! preg_match('/^(\d{1,2}):(\d{2})$/', $value, $matches)) {
            return [2, 0];
        }

        return [
            min((int) $matches[1], 23),
            min((int) $matches[2], 59),
        ];
    }
}
