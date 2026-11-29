<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Which staff screen an item's ticket goes to. */
enum Station: string implements HasLabel
{
    case Kitchen = 'kitchen';
    case Bar = 'bar';
    // Taken straight from the counter (bottled water, cake from the display): never on a screen.
    case Counter = 'counter';

    public function getLabel(): string
    {
        return match ($this) {
            self::Counter => 'No preparation (counter)',
            default => ucfirst($this->value),
        };
    }

    /** Kitchen and Bar have a screen; Counter never does. */
    public function hasScreen(): bool
    {
        return $this !== self::Counter;
    }
}
