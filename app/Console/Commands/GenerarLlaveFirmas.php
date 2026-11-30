<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Genera una llave nueva para cifrar firmas y huellas (config/firmas.php).
 *
 * Solo la imprime: no escribe el .env ni cambia nada. Quien la genera la copia a FIRMAS_KEY
 * (o FIRMAS_KEY_2 para rotar) y guarda una copia fuera del servidor.
 */
class GenerarLlaveFirmas extends Command
{
    protected $signature = 'firmas:llave';

    protected $description = 'Genera una llave de 32 bytes para cifrar las firmas y las huellas';

    /**
     * Imprime una llave aleatoria lista para el .env.
     */
    public function handle(): int
    {
        $this->line('FIRMAS_KEY=base64:'.base64_encode(random_bytes(32)));
        $this->warn('Guarde una copia fuera del servidor: sin esta llave las firmas y huellas cifradas no se pueden leer.');

        return self::SUCCESS;
    }
}
