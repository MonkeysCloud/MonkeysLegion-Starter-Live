<?php

declare(strict_types=1);

namespace App\Live;

use MonkeysLegion\Live\Attributes\{Action, State};
use MonkeysLegion\Live\LiveComponent;

final class StarterCounter extends LiveComponent
{
    #[State(readonly: true)]
    public int $count = 0;

    #[Action(renderless: true)]
    public function increment(int $amount = 1): void
    {
        if (in_array($amount, [1, 5], true)) {
            $this->count = min(1_000_000, $this->count + $amount);
        }
    }

    #[Action(renderless: true)]
    public function reset(): void
    {
        $this->count = 0;
    }

    public function render(): string
    {
        return '<section aria-label="Server counter">' . $this->content() . '</section>';
    }

    public function content(): string
    {
        return <<<HTML
        <p class="label accent">SERVER / SIGNED STATE</p>
        <h2 id="server-title">Send a PHP pulse</h2>
        <div class="server-readout"><span class="server-caption">Pulses confirmed</span><output id="server-count" aria-label="Pulses confirmed" aria-live="polite">{$this->count}</output></div>
        <p class="server-description">Each action makes a real round trip to PHP.</p>
        <div class="server-actions">
            <button class="button" type="button" ml:click="increment()">Increment on the server</button>
            <button class="button button-quiet" type="button" ml:click="increment(5)">Burst +5</button>
            <button class="button button-quiet" type="button" ml:click="reset()">Reset</button>
        </div>
        HTML;
    }
}
