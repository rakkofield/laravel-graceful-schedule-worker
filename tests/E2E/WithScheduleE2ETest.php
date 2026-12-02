<?php

declare(strict_types=1);

namespace RakkoInc\LaravelGracefulScheduleWorker\E2E;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * E2E test that a task defined with withSchedule() in bootstrap/app.php is left
 * to schedule:run and is not run by the worker.
 *
 * On Laravel 13, withSchedule() registers its callback with
 * afterResolving(Schedule::class), which the container also runs for
 * ClockAwareSchedule. ClockAwareSchedule ignores the tasks it adds. On Laravel 12,
 * withSchedule() resolves Schedule::class only, so the check passes without that.
 *
 * Checks both events() and dueEvents(), which the worker reads on each tick.
 * Both tasks run every minute, so they are due whenever the test runs.
 *
 * Runs only on an application with the Laravel 11+ structure (skeleton-l11),
 * because withSchedule() is set up in its bootstrap/app.php.
 *
 * @group e2e
 */
final class WithScheduleE2ETest extends TestCase
{
    /**
     * @testdox E2E.17 A withSchedule() task is in Schedule but not in ClockAwareSchedule events() or dueEvents()
     */
    public function testWithScheduleTaskIsNotInClockAwareSchedule(): void
    {
        // bootstrap/providers.php exists only in the Laravel 11+ structure
        if (!file_exists(SkeletonPath::get() . '/bootstrap/providers.php')) {
            $this->markTestSkipped('withSchedule() is set up only in the Laravel 11+ skeleton (skeleton-l11).');
        }

        $phpBinary = (new PhpExecutableFinder())->find(false);
        $process = new Process([$phpBinary, 'artisan', 'e2e:list-schedules'], SkeletonPath::get());
        $process->mustRun();
        $output = $process->getOutput();

        // The task was registered, so the check below is not vacuous
        $this->assertStringContainsString('schedule: echo with-schedule-task', $output);
        $this->assertSame(1, preg_match('/^graceful: .* hello$/m', $output), 'gracefulSchedule() tasks are missing');
        $this->assertStringNotContainsString('graceful: echo with-schedule-task', $output);
        $this->assertSame(1, preg_match('/^graceful-due: .* hello$/m', $output), 'dueEvents() is empty');
        $this->assertStringNotContainsString('graceful-due: echo with-schedule-task', $output);
    }
}
