<?php

namespace Tests\Unit\Academico\Documentacion;

use App\Rules\FirmaTrazos;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * La regla que acepta una firma solo si viene como trazos vectoriales válidos.
 */
class FirmaTrazosRuleTest extends TestCase
{
    /** @return array<string, mixed> */
    private function firmaValida(): array
    {
        return [
            'ancho' => 600,
            'alto' => 200,
            'trazos' => [
                [['x' => 10, 'y' => 20, 'p' => 0.5, 't' => 0], ['x' => 30, 'y' => 40, 'p' => 0.7, 't' => 12]],
                [['x' => 100, 'y' => 100]],
            ],
        ];
    }

    private function pasa(mixed $firma): bool
    {
        return Validator::make(['firma' => $firma], ['firma' => [new FirmaTrazos]])->passes();
    }

    /** @test */
    public function acepta_una_firma_valida_con_o_sin_presion_y_tiempo(): void
    {
        $this->assertTrue($this->pasa($this->firmaValida()));
    }

    /** @test */
    public function rechaza_lo_que_no_es_una_firma_de_trazos(): void
    {
        $this->assertFalse($this->pasa('data:image/png;base64,AAAA'), 'Una imagen no es un código de firma.');
        $this->assertFalse($this->pasa([]));
        $this->assertFalse($this->pasa(['ancho' => 600, 'alto' => 200]));
        $this->assertFalse($this->pasa(['ancho' => 600, 'alto' => 200, 'trazos' => []]));
        $this->assertFalse($this->pasa(['ancho' => 0, 'alto' => 200, 'trazos' => [[['x' => 1, 'y' => 1]]]]));
        $this->assertFalse($this->pasa(['ancho' => 600, 'alto' => 200, 'trazos' => [[]]]));
    }

    /** @test */
    public function rechaza_puntos_fuera_del_area_o_mal_formados(): void
    {
        foreach ([
            [['x' => 601, 'y' => 10]],
            [['x' => -1, 'y' => 10]],
            [['x' => 10, 'y' => 201]],
            [['x' => 'a', 'y' => 10]],
            [['y' => 10]],
            ['no-es-un-punto'],
            [['x' => 10, 'y' => 10, 'p' => 1.5]],
            [['x' => 10, 'y' => 10, 'p' => 'fuerte']],
        ] as $trazo) {
            $firma = $this->firmaValida();
            $firma['trazos'] = [$trazo];

            $this->assertFalse($this->pasa($firma), json_encode($trazo));
        }
    }

    /** @test */
    public function rechaza_firmas_con_demasiados_puntos(): void
    {
        config(['firmas.maximo_puntos_firma' => 3]);
        $firma = $this->firmaValida();
        $firma['trazos'] = [[['x' => 1, 'y' => 1], ['x' => 2, 'y' => 2], ['x' => 3, 'y' => 3], ['x' => 4, 'y' => 4]]];

        $this->assertFalse($this->pasa($firma));
    }
}
