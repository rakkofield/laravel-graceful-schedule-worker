<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use RakkoInc\LaravelGracefulScheduleWorker\Scheduling\ClockAwareSchedule;

/**
 * Prints the commands of the tasks in each schedule. Used by WithScheduleE2ETest only.
 */
class ListSchedules extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'e2e:list-schedules';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Print the tasks of ClockAwareSchedule (all and due) and of Schedule';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $gracefulSchedule = $this->laravel->make(ClockAwareSchedule::class);

        foreach ($gracefulSchedule->events() as $event) {
            $this->line('graceful: ' . $event->command);
        }

        // dueEvents() is what the worker reads on each tick
        foreach ($gracefulSchedule->dueEvents($this->laravel) as $event) {
            $this->line('graceful-due: ' . $event->command);
        }

        foreach ($this->laravel->make(Schedule::class)->events() as $event) {
            $this->line('schedule: ' . $event->command);
        }

        return 0;
    }
}
