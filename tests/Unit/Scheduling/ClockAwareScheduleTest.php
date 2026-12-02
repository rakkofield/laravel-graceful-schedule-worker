<?php

declare(strict_types=1);

namespace RakkoInc\LaravelGracefulScheduleWorker\Scheduling;

use DateTimeImmutable;
use Illuminate\Console\Scheduling\EventMutex;
use Illuminate\Console\Scheduling\SchedulingMutex;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;
use RakkoInc\LaravelGracefulScheduleWorker\Clock\FixedClock;
use RakkoInc\LaravelGracefulScheduleWorker\Clock\FreezableClock;
use RakkoInc\LaravelGracefulScheduleWorker\FakeApplication;

class ClockAwareScheduleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $container = new Container();
        Container::setInstance($container);

        $container->bind(EventMutex::class, function () {
            return new FakeEventMutex();
        });

        $container->bind(SchedulingMutex::class, function () {
            return new FakeSchedulingMutex();
        });
    }

    protected function tearDown(): void
    {
        Container::setInstance(null);
        parent::tearDown();
    }

    /**
     * @testdox CS.1 command() returns a ClockAwareEvent
     */
    public function testReturnsClockAwareEventFromCommand(): void
    {
        $clock = new FixedClock(new DateTimeImmutable('2024-01-01 12:00:00'));
        $schedule = new ClockAwareSchedule($clock, 'local', null, new TimezoneResolver());

        $event = $schedule->command('php artisan test');

        $this->assertInstanceOf(ClockAwareEvent::class, $event);
    }

    /**
     * @testdox CS.2 exec() returns a ClockAwareEvent
     */
    public function testReturnsClockAwareEventFromExec(): void
    {
        $clock = new FixedClock(new DateTimeImmutable('2024-01-01 12:00:00'));
        $schedule = new ClockAwareSchedule($clock, 'local', null, new TimezoneResolver());

        $event = $schedule->exec('ls -la');

        $this->assertInstanceOf(ClockAwareEvent::class, $event);
    }

    /**
     * @testdox CS.3 Can create ClockAwareEvents from multiple methods
     */
    public function testCreatesClockAwareEventsFromMultipleMethods(): void
    {
        $fixedTime = new DateTimeImmutable('2024-01-01 12:00:00');
        $clock = new FixedClock($fixedTime);
        $schedule = new ClockAwareSchedule($clock, 'local', null, new TimezoneResolver());

        $event1 = $schedule->command('php artisan test1');
        $event2 = $schedule->command('php artisan test2');
        $event3 = $schedule->exec('ls -la');

        $this->assertInstanceOf(ClockAwareEvent::class, $event1);
        $this->assertInstanceOf(ClockAwareEvent::class, $event2);
        $this->assertInstanceOf(ClockAwareEvent::class, $event3);
    }

    /**
     * @testdox CS.4 exec() handles parameters correctly
     */
    public function testExecHandlesParametersCorrectly(): void
    {
        $clock = new FixedClock(new DateTimeImmutable('2024-01-01 12:00:00'));
        $schedule = new ClockAwareSchedule($clock, 'local', null, new TimezoneResolver());

        $event = $schedule->exec('command', ['--foo' => 'bar', '--baz']);

        $this->assertInstanceOf(ClockAwareEvent::class, $event);
    }

    /**
     * @testdox CS.5 command() handles parameters correctly
     */
    public function testCommandHandlesParametersCorrectly(): void
    {
        $clock = new FixedClock(new DateTimeImmutable('2024-01-01 12:00:00'));
        $schedule = new ClockAwareSchedule($clock, 'local', null, new TimezoneResolver());

        $event = $schedule->command('php artisan test', ['--option' => 'value']);

        $this->assertInstanceOf(ClockAwareEvent::class, $event);
    }

    /**
     * @testdox CS.6 evaluateAt freezes the event's Clock
     */
    public function testEvaluateAtFreezesEventClock(): void
    {
        $innerTime = new DateTimeImmutable('2024-01-15 12:00:00');
        $frozenTime = new DateTimeImmutable('2024-01-15 10:30:00');
        $clock = new FixedClock($innerTime);
        $schedule = new ClockAwareSchedule($clock, 'local', null, new TimezoneResolver());

        $event = $schedule->exec('echo test');

        $schedule->evaluateAt($frozenTime, function () use ($event, $frozenTime) {
            // Verify the ClockAwareEvent's clock (= eventClock) returns the frozen time
            // Since expressionPasses is protected, verify clock->now() indirectly
            $reflection = new \ReflectionProperty(ClockAwareEvent::class, 'clock');
            $reflection->setAccessible(true);
            $eventClock = $reflection->getValue($event);

            $this->assertEquals($frozenTime, $eventClock->now());
        });
    }

    /**
     * @testdox CS.7 Unfreezes after evaluateAt completes
     */
    public function testEvaluateAtUnfreezesAfterCallback(): void
    {
        $innerTime = new DateTimeImmutable('2024-01-15 12:00:00');
        $frozenTime = new DateTimeImmutable('2024-01-15 10:30:00');
        $clock = new FixedClock($innerTime);
        $schedule = new ClockAwareSchedule($clock, 'local', null, new TimezoneResolver());

        $event = $schedule->exec('echo test');

        $schedule->evaluateAt($frozenTime, function () {
            // no-op
        });

        // After evaluateAt completes, the event returns to the live clock
        $reflection = new \ReflectionProperty(ClockAwareEvent::class, 'clock');
        $reflection->setAccessible(true);
        $eventClock = $reflection->getValue($event);

        $this->assertEquals($innerTime, $eventClock->now());
    }

    /**
     * @testdox CS.8 exec() passes a FreezableClock to the event
     */
    public function testExecPassesFreezableClockToEvent(): void
    {
        $clock = new FixedClock(new DateTimeImmutable('2024-01-01 12:00:00'));
        $schedule = new ClockAwareSchedule($clock, 'local', null, new TimezoneResolver());

        $event = $schedule->exec('echo test');

        $reflection = new \ReflectionProperty(ClockAwareEvent::class, 'clock');
        $reflection->setAccessible(true);
        $eventClock = $reflection->getValue($event);

        $this->assertInstanceOf(FreezableClock::class, $eventClock);
    }

    /**
     * @testdox CS.14 exec passes defaultDispatcherType to ClockAwareEvent
     */
    public function testExecPassesDefaultDispatcherTypeToClockAwareEvent(): void
    {
        $clock = new FixedClock(new DateTimeImmutable('2024-01-01 12:00:00'));
        $schedule = new ClockAwareSchedule($clock, 'stepfunctions', null, new TimezoneResolver());

        $event = $schedule->exec('echo test');

        $this->assertInstanceOf(ClockAwareEvent::class, $event);
        $this->assertSame('stepfunctions', $event->getDispatcherType());
    }

    /**
     * @testdox CS.15 default dispatcherType is 'local' when not specified
     */
    public function testDefaultDispatcherTypeIsLocalWhenNotSpecified(): void
    {
        $clock = new FixedClock(new DateTimeImmutable('2024-01-01 12:00:00'));
        $schedule = new ClockAwareSchedule($clock, 'local', null, new TimezoneResolver());

        $event = $schedule->exec('echo test');

        $this->assertInstanceOf(ClockAwareEvent::class, $event);
        $this->assertSame('local', $event->getDispatcherType());
    }

    /**
     * @testdox CS.16 command() builds correct rawCommand array
     * @dataProvider rawCommandProvider
     * @param string $command
     * @param array<mixed> $parameters
     * @param string[] $expected
     */
    public function testCommandRawCommand(string $command, array $parameters, array $expected): void
    {
        $clock = new FixedClock(new DateTimeImmutable('2024-01-01 12:00:00'));
        $schedule = new ClockAwareSchedule($clock, 'local', null, new TimezoneResolver());

        $event = $schedule->command($command, $parameters);

        $this->assertSame($expected, $event->getRawCommand());
    }

    /**
     * @return array<string, array{string, array<mixed>, string[]}>
     */
    public function rawCommandProvider(): array
    {
        return [
            'command name only' => [
                'report:daily', [], ['report:daily'],
            ],
            'long option with string value' => [
                'report:daily', ['--verbose' => 'yes'], ['report:daily', '--verbose=yes'],
            ],
            'long option with array values' => [
                'deploy:run', ['--tag' => ['a', 'b']], ['deploy:run', '--tag=a', '--tag=b'],
            ],
            'short option with array values' => [
                'deploy:run', ['-t' => ['a', 'b']], ['deploy:run', '-t', 'a', '-t', 'b'],
            ],
            'positional arguments' => [
                'deploy:run', ['arg1', 'arg2'], ['deploy:run', 'arg1', 'arg2'],
            ],
            'numeric key array expands values' => [
                'deploy:run', [['a', 'b']], ['deploy:run', 'a', 'b'],
            ],
            'space-containing value' => [
                'deploy:run',
                ['--message' => 'fix: spaces in message'],
                ['deploy:run', '--message=fix: spaces in message'],
            ],
            'flag as positional (long)' => [
                'task:run', ['--force'], ['task:run', '--force'],
            ],
            'flag as positional (short)' => [
                'task:run', ['-v'], ['task:run', '-v'],
            ],
            'integer value' => [
                'task:run', ['--workers' => 5], ['task:run', '--workers=5'],
            ],
            'boolean true becomes 1' => [
                'task:run', ['--force' => true], ['task:run', '--force=1'],
            ],
            'boolean false becomes empty' => [
                'task:run', ['--flag' => false], ['task:run', '--flag='],
            ],
            'null value becomes empty' => [
                'task:run', ['--option' => null], ['task:run', '--option='],
            ],
            'mixed parameters' => [
                'deploy:run',
                ['--tag' => ['v1', 'v2'], '-v', 'positional', '--workers' => 3],
                ['deploy:run', '--tag=v1', '--tag=v2', '-v', 'positional', '--workers=3'],
            ],
            'value containing double quotes' => [
                'task:run', ['--title' => 'A "real" test'], ['task:run', '--title=A "real" test'],
            ],
            'hyphen-starting positional argument' => [
                'task:run', ['-1 minute'], ['task:run', '-1 minute'],
            ],
            'non-flag string key with array values' => [
                'deploy:run', ['foo' => ['bar', 'baz']], ['deploy:run', 'bar', 'baz'],
            ],
            'command string with inline single argument' => [
                'update-header-announces 1', [], ['update-header-announces', '1'],
            ],
            'command string with inline multiple arguments' => [
                'post-knowledge-content twitter', [], ['post-knowledge-content', 'twitter'],
            ],
            'command string with inline argument and extra parameters' => [
                'report:daily yesterday',
                ['--verbose' => 'yes'],
                ['report:daily', 'yesterday', '--verbose=yes'],
            ],
            'command string with multiple spaces collapsed' => [
                "foo   bar\tbaz", [], ['foo', 'bar', 'baz'],
            ],
            'command string with surrounding whitespace is trimmed' => [
                '  report:daily  ', [], ['report:daily'],
            ],
            'command string trimmed then split with parameters' => [
                "\treport:daily yesterday\n", ['--verbose' => 'yes'],
                ['report:daily', 'yesterday', '--verbose=yes'],
            ],
            'command string with embedded newline is split' => [
                "foo\nbar", [], ['foo', 'bar'],
            ],
        ];
    }

    /**
     * @testdox CS.26 command() throws InvalidArgumentException for empty command
     */
    public function testCommandThrowsForEmptyCommand(): void
    {
        $clock = new FixedClock(new DateTimeImmutable('2024-01-01 12:00:00'));
        $schedule = new ClockAwareSchedule($clock, 'local', null, new TimezoneResolver());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Command must not be empty.');

        $schedule->command('');
    }

    /**
     * @testdox CS.27 command() throws InvalidArgumentException for whitespace-only command
     */
    public function testCommandThrowsForWhitespaceOnlyCommand(): void
    {
        $clock = new FixedClock(new DateTimeImmutable('2024-01-01 12:00:00'));
        $schedule = new ClockAwareSchedule($clock, 'local', null, new TimezoneResolver());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Command must not be empty.');

        $schedule->command("  \t\n  ");
    }

    /**
     * @testdox CS.18 exec() does not set rawCommand
     */
    public function testExecDoesNotSetRawCommand(): void
    {
        $clock = new FixedClock(new DateTimeImmutable('2024-01-01 12:00:00'));
        $schedule = new ClockAwareSchedule($clock, 'local', null, new TimezoneResolver());

        $event = $schedule->exec('echo test');

        $this->assertNull($event->getRawCommand());
    }

    /**
     * @testdox CS.24 command() resolves class-based command to its name
     */
    public function testCommandResolvesClassBasedCommandToItsName(): void
    {
        $clock = new FixedClock(new DateTimeImmutable('2024-01-01 12:00:00'));
        $schedule = new ClockAwareSchedule($clock, 'local', null, new TimezoneResolver());

        $event = $schedule->command(StubCommand::class);

        $this->assertSame(['stub:command'], $event->getRawCommand());
    }

    /**
     * @testdox CS.25 command() resolves class-based command with parameters
     */
    public function testCommandResolvesClassBasedCommandWithParameters(): void
    {
        $clock = new FixedClock(new DateTimeImmutable('2024-01-01 12:00:00'));
        $schedule = new ClockAwareSchedule($clock, 'local', null, new TimezoneResolver());

        $event = $schedule->command(StubCommand::class, ['--force', '--count' => 3]);

        $this->assertSame(['stub:command', '--force', '--count=3'], $event->getRawCommand());
    }

    /**
     * @testdox CS.28 events() leaves out the events added after stopAcceptingEvents()
     */
    public function testEventsLeavesOutEventsAddedAfterStopAcceptingEvents(): void
    {
        $clock = new FixedClock(new DateTimeImmutable('2024-01-01 12:00:00'));
        $schedule = new ClockAwareSchedule($clock, 'local', null, new TimezoneResolver());

        $schedule->exec('echo graceful')->everyMinute();
        $schedule->stopAcceptingEvents();
        $schedule->exec('echo added-later')->everyMinute();
        $schedule->call(function () {
        })->everyMinute();

        $events = $schedule->events();

        $this->assertCount(1, $events);
        $this->assertStringContainsString('graceful', $events[0]->command);
    }

    /**
     * @testdox CS.29 dueEvents() leaves out the events added after stopAcceptingEvents()
     */
    public function testDueEventsLeavesOutEventsAddedAfterStopAcceptingEvents(): void
    {
        $clock = new FixedClock(new DateTimeImmutable('2024-01-01 12:00:00'));
        $schedule = new ClockAwareSchedule($clock, 'local', null, new TimezoneResolver());

        $schedule->exec('echo graceful')->everyMinute();
        $schedule->stopAcceptingEvents();
        $schedule->exec('echo added-later')->everyMinute();

        $dueEvents = array_values($schedule->dueEvents(new FakeApplication())->all());

        $this->assertCount(1, $dueEvents);
        $this->assertStringContainsString('graceful', $dueEvents[0]->command);
    }

    /**
     * @testdox CS.30 A second stopAcceptingEvents() keeps leaving out the events added in between
     */
    public function testSecondStopAcceptingEventsKeepsLeavingOutEventsAddedInBetween(): void
    {
        $clock = new FixedClock(new DateTimeImmutable('2024-01-01 12:00:00'));
        $schedule = new ClockAwareSchedule($clock, 'local', null, new TimezoneResolver());

        $schedule->exec('echo graceful')->everyMinute();
        $schedule->stopAcceptingEvents();
        $schedule->exec('echo added-later')->everyMinute();
        $schedule->stopAcceptingEvents();

        $events = $schedule->events();

        $this->assertCount(1, $events);
        $this->assertStringContainsString('graceful', $events[0]->command);
    }

    /**
     * @testdox CS.31 Attributes declared before command() are applied to the ClockAwareEvent
     */
    public function testAttributesDeclaredBeforeCommandAreApplied(): void
    {
        $clock = new FixedClock(new DateTimeImmutable('2024-01-01 12:00:00'));
        $schedule = new ClockAwareSchedule($clock, 'local', null, new TimezoneResolver());

        $event = $schedule->hourly()->withoutOverlapping(30)->command('stub:command');

        $this->assertSame('0 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(30, $event->expiresAt);
        // The pending attributes are used once
        $this->assertSame('* * * * *', $schedule->exec('echo next')->expression);
    }

    /**
     * @testdox CS.32 group() attributes are applied to the ClockAwareEvents in the group
     */
    public function testGroupAttributesAreApplied(): void
    {
        $clock = new FixedClock(new DateTimeImmutable('2024-01-01 12:00:00'));
        $schedule = new ClockAwareSchedule($clock, 'local', null, new TimezoneResolver());

        $schedule->hourly()->withoutOverlapping(30)->group(function (ClockAwareSchedule $schedule) {
            $schedule->command('stub:first');
            $schedule->exec('echo second');
        });

        $events = $schedule->events();

        $this->assertCount(2, $events);
        foreach ($events as $event) {
            $this->assertInstanceOf(ClockAwareEvent::class, $event);
            $this->assertSame('0 * * * *', $event->expression);
            $this->assertTrue($event->withoutOverlapping);
            $this->assertSame(30, $event->expiresAt);
        }
    }

    /**
     * @testdox CS.33 timeoutAfter() wider than the lock of a group withoutOverlapping() throws InvalidArgumentException
     */
    public function testTimeoutAfterWiderThanGroupWithoutOverlappingThrows(): void
    {
        $clock = new FixedClock(new DateTimeImmutable('2024-01-01 12:00:00'));
        $schedule = new ClockAwareSchedule($clock, 'local', null, new TimezoneResolver());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('timeoutAfter(1800) must be shorter than the withoutOverlapping(30) lock');

        $schedule->everyMinute()->withoutOverlapping(30)->group(function (ClockAwareSchedule $schedule) {
            $schedule->command('stub:command')->timeoutAfter(1800);
        });
    }

    /**
     * @testdox CS.34 group() withoutOverlapping() passes releaseOnTerminationSignals to the event (Laravel 13.2+)
     */
    public function testGroupWithoutOverlappingPassesReleaseOnTerminationSignals(): void
    {
        if (!property_exists(\Illuminate\Console\Scheduling\Event::class, 'releaseOnTerminationSignals')) {
            $this->markTestSkipped('releaseOnTerminationSignals exists on Laravel 13.2+ only.');
        }

        $clock = new FixedClock(new DateTimeImmutable('2024-01-01 12:00:00'));
        $schedule = new ClockAwareSchedule($clock, 'local', null, new TimezoneResolver());

        $schedule->everyMinute()->withoutOverlapping(30, false)->group(function (ClockAwareSchedule $schedule) {
            $schedule->command('stub:command');
        });

        $event = $schedule->events()[0];

        $this->assertSame(30, $event->expiresAt);
        $this->assertFalse($event->releaseOnTerminationSignals);
    }
}
