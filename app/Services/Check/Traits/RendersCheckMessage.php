<?php

namespace App\Services\Check\Traits;

/**
 * Renders the message text for a class with check, line_number, value and type properties.
 */
trait RendersCheckMessage
{
    public function message(): string
    {
        return $this->check->message([
            'line' => $this->line_number,
            'value' => $this->value,
            'type' => $this->type,
        ]);
    }
}
