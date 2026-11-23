<?php

// MAX – basis: de startpagina stuurt door naar Importeren.

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    // MAX – basis: "/" gaat naar /importeren.
    public function test_startpagina_gaat_naar_importeren(): void
    {
        $this->get('/')->assertRedirect('/importeren');
    }
}
