<?php
declare(strict_types=1);

namespace App\Live;

use MonkeysLegion\Live\Attributes\{Action, State};
use MonkeysLegion\Live\LiveComponent;

final class StarterCounter extends LiveComponent
{
    #[State(readonly: true)]
    public int $count = 0;

    #[Action]
    public function increment(): void
    {
        $this->count = min(1_000_000, $this->count + 1);
    }

    public function render(): string
    {
        return '<section aria-label="Server counter">' . $this->content() . '</section>';
    }

    public function content(): string
    {
        return <<<HTML
        <p>Server count: <output id="server-count" aria-live="polite">{$this->count}</output></p>
        <button type="button" ml:click="increment()">Increment on the server</button>
        HTML;
    }
}
