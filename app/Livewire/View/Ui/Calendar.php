<?php

declare(strict_types=1);

namespace App\Livewire\View\Ui;

use Carbon\CarbonImmutable;
use Flux\DateRange;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Development page for single, multiple and range calendar bindings.
 */
#[Layout('ui.layout')]
class Calendar extends Component
{
    public ?string $date = null;

    public ?CarbonImmutable $carbonDate = null;

    public ?DateRange $typedRange = null;

    /**
     * @var array<int, string>
     */
    public array $dates = [];

    /**
     * @var array{start: ?string, end: ?string}
     */
    public array $range = ['start' => null, 'end' => null];

    public function mount(): void
    {
        $this->date = '2026-02-10';
        $this->carbonDate = CarbonImmutable::parse('2026-02-10');
        $this->typedRange = new DateRange(
            CarbonImmutable::parse('2026-02-01'),
            CarbonImmutable::parse('2026-02-05'),
        );
        $this->dates = [];
        $this->range = [
            'start' => '2026-02-01',
            'end' => '2026-02-05',
        ];
    }

    public function render(): View
    {
        return view('ui.calendar');
    }

    /**
     * Move the single-date demo five days ahead of its selected date.
     */
    public function moveSingleDate(): void
    {
        $this->date = CarbonImmutable::parse((string) $this->date)->addDays(5)->format('Y-m-d');
    }
}
