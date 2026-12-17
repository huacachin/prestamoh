<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Quita el resaltado de la previa del contrato (16/10/2026: ContratoVm::v()
     * envuelve cada dato variable en <span class="variable">) para asertar
     * sobre el texto corrido.
     */
    protected function sinResaltado(string $html): string
    {
        return (string) preg_replace('#<span class="variable">(.*?)</span>#su', '$1', $html);
    }

    /**
     * Hoja de estilos de las pantallas de un módulo (17/12/2026: las reglas que
     * iban en un <style> dentro de cada vista viven en app/vistas/_{modulo}.scss
     * y ya no llegan en el HTML del componente).
     */
    protected function estilosDeLasVistas(string $modulo): string
    {
        return (string) file_get_contents(public_path("assets/scss/app/vistas/_{$modulo}.scss"));
    }
}
