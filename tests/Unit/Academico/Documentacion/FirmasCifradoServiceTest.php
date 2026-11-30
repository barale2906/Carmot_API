<?php

namespace Tests\Unit\Academico\Documentacion;

use App\Services\Academico\Documentacion\FirmasCifradoService;
use RuntimeException;
use Tests\TestCase;

/**
 * El cifrado de firmas y huellas: llave propia, id de llave dentro del valor y detección de alteraciones.
 */
class FirmasCifradoServiceTest extends TestCase
{
    private FirmasCifradoService $servicio;

    protected function setUp(): void
    {
        parent::setUp();

        $this->servicio = new FirmasCifradoService;
    }

    /** @test */
    public function cifra_y_descifra_sin_dejar_el_texto_en_claro(): void
    {
        $secreto = '{"trazos":[[{"x":1,"y":2}]]} huella-secreta';

        $cifrado = $this->servicio->cifrar($secreto);

        $this->assertStringNotContainsString('huella-secreta', $cifrado);
        $this->assertStringNotContainsString('trazos', $cifrado);
        $this->assertStringStartsWith('1:', $cifrado, 'Lleva el id de la llave.');
        $this->assertSame($secreto, $this->servicio->descifrar($cifrado));
    }

    /** @test */
    public function cifrar_dos_veces_el_mismo_texto_da_valores_distintos(): void
    {
        $this->assertNotSame($this->servicio->cifrar('igual'), $this->servicio->cifrar('igual'));
    }

    /** @test */
    public function rechaza_un_valor_alterado(): void
    {
        [$id, $codigo] = explode(':', $this->servicio->cifrar('dato'), 2);
        $bytes = base64_decode($codigo);
        $bytes[strlen($bytes) - 1] = $bytes[strlen($bytes) - 1] ^ "\x01";

        $this->expectException(RuntimeException::class);
        $this->servicio->descifrar($id.':'.base64_encode($bytes));
    }

    /** @test */
    public function rechaza_un_valor_con_el_id_de_llave_cambiado(): void
    {
        config(['firmas.llaves.2' => 'base64:'.base64_encode(str_repeat('z', 32))]);
        [, $codigo] = explode(':', $this->servicio->cifrar('dato'), 2);

        $this->expectException(RuntimeException::class);
        $this->servicio->descifrar('2:'.$codigo);
    }

    /** @test */
    public function rechaza_valores_dañados(): void
    {
        foreach (['', 'sin-separador', '1:no-es-base64!!', '1:'.base64_encode('corto')] as $dañado) {
            try {
                $this->servicio->descifrar($dañado);
                $this->fail("Debió rechazar «{$dañado}».");
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** @test */
    public function al_rotar_la_llave_lo_anterior_se_sigue_leyendo(): void
    {
        $viejo = $this->servicio->cifrar('firma antigua');

        config([
            'firmas.llaves.2' => 'base64:'.base64_encode(str_repeat('n', 32)),
            'firmas.llave_actual' => '2',
        ]);
        $nuevo = $this->servicio->cifrar('firma nueva');

        $this->assertStringStartsWith('1:', $viejo);
        $this->assertStringStartsWith('2:', $nuevo);
        $this->assertSame('firma antigua', $this->servicio->descifrar($viejo));
        $this->assertSame('firma nueva', $this->servicio->descifrar($nuevo));
    }

    /** @test */
    public function sin_llave_configurada_falla_con_un_mensaje_claro(): void
    {
        config(['firmas.llaves' => []]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('FIRMAS_KEY');
        $this->servicio->cifrar('dato');
    }

    /** @test */
    public function una_llave_de_longitud_incorrecta_se_rechaza(): void
    {
        config(['firmas.llaves.1' => 'base64:'.base64_encode('corta')]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('32 bytes');
        $this->servicio->cifrar('dato');
    }

    /** @test */
    public function el_resumen_es_un_sha256_estable(): void
    {
        $this->assertSame(hash('sha256', 'huella'), $this->servicio->resumen('huella'));
        $this->assertSame(64, strlen($this->servicio->resumen('huella')));
    }
}
