<?php

declare(strict_types=1);

namespace RakkoInc\LaravelGracefulScheduleWorker\Console;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\EventMutex;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Console\Scheduling\SchedulingMutex;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;
use RakkoInc\LaravelGracefulScheduleWorker\Clock\ClockInterface;
use RakkoInc\LaravelGracefulScheduleWorker\Clock\FixedClock;
use RakkoInc\LaravelGracefulScheduleWorker\Scheduling\ClockAwareEvent;
use RakkoInc\LaravelGracefulScheduleWorker\Scheduling\ClockAwareSchedule;
use RakkoInc\LaravelGracefulScheduleWorker\Scheduling\FakeEventMutex;
use RakkoInc\LaravelGracefulScheduleWorker\Scheduling\FakeSchedulingMutex;
use RakkoInc\LaravelGracefulScheduleWorker\Scheduling\TimezoneResolver;

class UsesClockAwareScheduleTest extends TestCase
{
    /** @var Container */
    private $container;

    protected function setUp(): void
    {
        parent::setUp();

        $this->container = new Container();
        Container::setInstance($this->container);

        $this->container->bind(EventMutex::class, function () {
            return new FakeEventMutex();
        });

        $this->container->bind(SchedulingMutex::class, function () {
            return new FakeSchedulingMutex();
        });

        $this->container->singleton(ClockInterface::class, function () {
            return new FixedClock(new \DateTimeImmutable('2024-01-15 12:00:00'));
        });

        $this->container->singleton('config', function () {
            return new \Illuminate\Config\Repository([
                'graceful-scheduler' => ['dispatch' => 'local'],
            ]);
        });
    }

    protected function tearDown(): void
    {
        Container::setInstance(null);
        parent::tearDown();
    }

    /**
     * @testdox UCS.1 Schedule::class stays a plain Schedule
     */
    public function testScheduleStaysPlainSchedule(): void
    {
        $kernel = new FakeKernelWithTrait();
        $kernel->bootstrap();

        $schedule = $this->container->make(Schedule::class);

        $this->assertInstanceOf(Schedule::class, $schedule);
        $this->assertNotInstanceOf(ClockAwareSchedule::class, $schedule);
    }

    /**
     * @testdox UCS.2 gracefulSchedule receives the ClockAwareSchedule instance
     */
    public function testGracefulScheduleReceivesClockAwareSchedule(): void
    {
        $kernel = new FakeKernelWithTrait();
        $kernel->bootstrap();

        $schedule = $this->container->make(ClockAwareSchedule::class);

        $this->assertSame($schedule, $kernel->receivedSchedule);
    }

    /**
     * @testdox UCS.3 scheduleTimezone is passed to ClockAwareSchedule
     */
    public function testScheduleTimezoneIsPassedToClockAwareSchedule(): void
    {
        $kernel = new FakeKernelWithTrait('Asia/Tokyo');
        $kernel->bootstrap();

        /** @var ClockAwareSchedule $schedule */
        $schedule = $this->container->make(ClockAwareSchedule::class);

        $event = $schedule->exec('echo test');
        $this->assertInstanceOf(\DateTimeZone::class, $event->timezone);
        $this->assertSame('Asia/Tokyo', $event->timezone->getName());
    }

    /**
     * @testdox UCS.4 Both singletons are resolved only once
     */
    public function testBothSingletonsAreResolvedOnlyOnce(): void
    {
        $kernel = new FakeKernelWithTrait();
        $kernel->bootstrap();

        $schedule1 = $this->container->make(Schedule::class);
        $schedule2 = $this->container->make(Schedule::class);
        $this->assertSame($schedule1, $schedule2);

        $clockAware1 = $this->container->make(ClockAwareSchedule::class);
        $clockAware2 = $this->container->make(ClockAwareSchedule::class);
        $this->assertSame($clockAware1, $clockAware2);
    }

    /**
     * @testdox UCS.5 ClockAwareSchedule uses injected ClockInterface
     */
    public function testClockAwareScheduleUsesInjectedClock(): void
    {
        $kernel = new FakeKernelWithTrait();
        $kernel->defineTasks = function (ClockAwareSchedule $schedule) {
            $schedule->exec('echo every-minute')->everyMinute();
            $schedule->exec('echo daily-three')->dailyAt('03:00');
        };
        $kernel->bootstrap();

        /** @var ClockAwareSchedule $schedule */
        $schedule = $this->container->make(ClockAwareSchedule::class);

        $frozenTime = new \DateTimeImmutable('2024-01-15 03:00:00');
        $dueEvents = [];

        $schedule->evaluateAt($frozenTime, function () use ($schedule, &$dueEvents) {
            $app = new \RakkoInc\LaravelGracefulScheduleWorker\FakeApplication();
            $dueEvents = $schedule->dueEvents($app)->all();
        });

        $this->assertCount(2, $dueEvents);
    }

    /**
     * @testdox UCS.6 Schedule::class and ClockAwareSchedule::class are separate instances
     */
    public function testScheduleAndClockAwareScheduleAreSeparateInstances(): void
    {
        $kernel = new FakeKernelWithTrait();
        $kernel->bootstrap();

        $viaSchedule = $this->container->make(Schedule::class);
        $viaClockAware = $this->container->make(ClockAwareSchedule::class);

        $this->assertNotSame($viaSchedule, $viaClockAware);
    }

    /**
     * @testdox UCS.7 schedule() events are native Event type (not ClockAwareEvent)
     */
    public function testScheduleEventsAreNativeEventType(): void
    {
        $kernel = new FakeKernelWithGradualMigration();
        $kernel->bootstrap();

        $this->container->make(Schedule::class);

        $this->assertCount(1, $kernel->scheduleEvents);
        $this->assertInstanceOf(Event::class, $kernel->scheduleEvents[0]);
        $this->assertNotInstanceOf(ClockAwareEvent::class, $kernel->scheduleEvents[0]);
    }

    /**
     * @testdox UCS.8 gracefulSchedule() events are ClockAwareEvent type
     */
    public function testGracefulScheduleEventsAreClockAwareEventType(): void
    {
        $kernel = new FakeKernelWithGradualMigration();
        $kernel->bootstrap();

        $this->container->make(ClockAwareSchedule::class);

        $this->assertCount(1, $kernel->gracefulScheduleEvents);
        $this->assertInstanceOf(ClockAwareEvent::class, $kernel->gracefulScheduleEvents[0]);
    }

    /**
     * @testdox UCS.9 schedule() and gracefulSchedule() events are separated into different Schedule instances
     */
    public function testEventsAreSeparatedIntoDifferentScheduleInstances(): void
    {
        $kernel = new FakeKernelWithGradualMigration();
        $kernel->bootstrap();

        /** @var Schedule $nativeSchedule */
        $nativeSchedule = $this->container->make(Schedule::class);
        /** @var ClockAwareSchedule $gracefulSchedule */
        $gracefulSchedule = $this->container->make(ClockAwareSchedule::class);

        // Native schedule contains only native events
        $nativeEvents = $nativeSchedule->events();
        $this->assertCount(1, $nativeEvents);
        $this->assertNotInstanceOf(ClockAwareEvent::class, $nativeEvents[0]);

        // Graceful schedule contains only ClockAwareEvents
        $gracefulEvents = $gracefulSchedule->events();
        $this->assertCount(1, $gracefulEvents);
        $this->assertInstanceOf(ClockAwareEvent::class, $gracefulEvents[0]);
    }

    /**
     * @testdox UCS.10 Default empty implementation is used when gracefulSchedule() is not overridden
     */
    public function testDefaultGracefulScheduleIsEmpty(): void
    {
        $kernel = new FakeKernelWithTrait();
        $kernel->bootstrap();

        /** @var ClockAwareSchedule $schedule */
        $schedule = $this->container->make(ClockAwareSchedule::class);

        $this->assertCount(0, $schedule->events());
    }

    /**
     * @testdox UCS.11 config dispatch type is passed to ClockAwareSchedule events
     */
    public function testConfigDispatchTypeIsPassedToClockAwareScheduleEvents(): void
    {
        // Register a config repository with graceful-scheduler.dispatch = 'stepfunctions'
        $this->container->singleton('config', function () {
            return new \Illuminate\Config\Repository([
                'graceful-scheduler' => ['dispatch' => 'stepfunctions'],
            ]);
        });

        $kernel = new FakeKernelWithGradualMigration();
        $kernel->bootstrap();

        // Resolve the ClockAwareSchedule singleton to trigger schedule registration
        $this->container->make(ClockAwareSchedule::class);

        // gracefulSchedule() events should have 'stepfunctions' as default dispatcherType
        $this->assertCount(1, $kernel->gracefulScheduleEvents);
        $event = $kernel->gracefulScheduleEvents[0];
        $this->assertInstanceOf(ClockAwareEvent::class, $event);
        $this->assertSame('stepfunctions', $event->getDispatcherType());
    }

    /**
     * @testdox UCS.12 bootstrap() alone registers ClockAwareSchedule with gracefulSchedule() events
     */
    public function testBootstrapAloneRegistersClockAwareSchedule(): void
    {
        $kernel = new FakeKernelWithGradualMigration();
        $kernel->bootstrap();

        /** @var ClockAwareSchedule $schedule */
        $schedule = $this->container->make(ClockAwareSchedule::class);

        $this->assertInstanceOf(ClockAwareSchedule::class, $schedule);
        $this->assertCount(1, $schedule->events());
        $this->assertInstanceOf(ClockAwareEvent::class, $schedule->events()[0]);
    }

    /**
     * @testdox UCS.13 A second bootstrap() keeps the already resolved ClockAwareSchedule instance
     */
    public function testSecondBootstrapKeepsResolvedInstance(): void
    {
        $kernel = new FakeKernelWithGradualMigration();

        $kernel->bootstrap();
        $first = $this->container->make(ClockAwareSchedule::class);

        $kernel->bootstrap();
        $second = $this->container->make(ClockAwareSchedule::class);

        $this->assertSame($first, $second);
        $this->assertCount(1, $kernel->gracefulScheduleEvents);
    }

    /**
     * @testdox UCS.15 bootstrap() does not replace a ClockAwareSchedule::class binding made beforehand
     */
    public function testBootstrapDoesNotReplaceExistingBinding(): void
    {
        $existing = new ClockAwareSchedule(
            $this->container->make(ClockInterface::class),
            'local',
            null,
            new TimezoneResolver()
        );
        $this->container->instance(ClockAwareSchedule::class, $existing);

        $kernel = new FakeKernelWithGradualMigration();
        $kernel->bootstrap();

        $this->assertSame($existing, $this->container->make(ClockAwareSchedule::class));
        $this->assertCount(0, $kernel->gracefulScheduleEvents);
    }

    /**
     * @testdox UCS.16 A kernel's own bootstrap() calling registerClockAwareSchedule() registers it (README)
     */
    public function testCustomBootstrapCallingRegisterRegistersClockAwareSchedule(): void
    {
        $kernel = new FakeKernelWithCustomBootstrap();
        $kernel->bootstrap();

        /** @var ClockAwareSchedule $schedule */
        $schedule = $this->container->make(ClockAwareSchedule::class);

        $this->assertTrue($kernel->customBootstrapped);
        $this->assertCount(1, $schedule->events());
        $this->assertInstanceOf(ClockAwareEvent::class, $schedule->events()[0]);
    }

    /**
     * @testdox UCS.17 A kernel's own bootstrap() not calling registerClockAwareSchedule() leaves it unregistered
     */
    public function testCustomBootstrapNotCallingRegisterLeavesClockAwareScheduleUnbound(): void
    {
        $kernel = new FakeKernelWithCustomBootstrap(false);
        $kernel->bootstrap();

        $this->assertTrue($kernel->customBootstrapped);
        $this->assertFalse($this->container->bound(ClockAwareSchedule::class));
    }

    /**
     * @testdox UCS.18 Tasks added by an afterResolving(Schedule::class) callback are not in ClockAwareSchedule
     */
    public function testTasksAddedByAfterResolvingCallbackAreIgnored(): void
    {
        // Laravel 13 withSchedule() and packages calling callAfterResolving(Schedule::class)
        // register their callbacks this way. The container also runs them for
        // ClockAwareSchedule, a subclass of Schedule.
        $this->container->afterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->exec('echo with-schedule-task')->everyMinute();
        });

        $kernel = new FakeKernelWithGradualMigration();
        $kernel->bootstrap();

        /** @var ClockAwareSchedule $gracefulSchedule */
        $gracefulSchedule = $this->container->make(ClockAwareSchedule::class);

        $this->assertCount(1, $gracefulSchedule->events());
        $this->assertSame($kernel->gracefulScheduleEvents, $gracefulSchedule->events());
    }

    /**
     * @testdox UCS.19 Tasks added by afterResolving(ClockAwareSchedule::class) are not in ClockAwareSchedule
     */
    public function testTasksAddedByAfterResolvingClockAwareScheduleAreIgnored(): void
    {
        // The worker's tasks are the ones defined in gracefulSchedule()
        $this->container->afterResolving(ClockAwareSchedule::class, function (ClockAwareSchedule $schedule) {
            $schedule->exec('echo added-after-resolving')->everyMinute();
        });

        $kernel = new FakeKernelWithGradualMigration();
        $kernel->bootstrap();

        /** @var ClockAwareSchedule $gracefulSchedule */
        $gracefulSchedule = $this->container->make(ClockAwareSchedule::class);

        $this->assertCount(1, $gracefulSchedule->events());
        $this->assertSame($kernel->gracefulScheduleEvents, $gracefulSchedule->events());
    }
}
