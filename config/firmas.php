<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cifrado de firmas y huellas
    |--------------------------------------------------------------------------
    |
    | Las firmas (trazos) y las huellas (plantillas ISO/IEC 19794-2) se guardan
    | cifradas con AES-256-GCM y una llave propia, independiente de APP_KEY: rotar
    | APP_KEY no debe dejar ilegibles los datos biométricos.
    |
    | Cada fila guarda el `llave_id` con el que se cifró, así que se puede rotar:
    |   1. Agregar la llave nueva en `llaves` con un id nuevo (FIRMAS_KEY_2…).
    |   2. Poner ese id en `llave_actual` (FIRMAS_LLAVE_ID): lo nuevo se cifra con ella.
    |   3. Conservar las llaves anteriores mientras queden filas con su `llave_id`.
    |
    | Cada llave son 32 bytes aleatorios codificados en base64 con el prefijo `base64:`.
    | Se genera con `php artisan firmas:llave`. Perderla deja ilegibles las firmas
    | cifradas con ella: guardar una copia fuera del servidor.
    |
    */

    'llave_actual' => env('FIRMAS_LLAVE_ID', '1'),

    'llaves' => array_filter([
        '1' => env('FIRMAS_KEY'),
        '2' => env('FIRMAS_KEY_2'),
        '3' => env('FIRMAS_KEY_3'),
    ]),

    /*
    |--------------------------------------------------------------------------
    | Límites de lo que se acepta capturar
    |--------------------------------------------------------------------------
    */

    'maximo_puntos_firma' => 20000,

    'maximo_bytes_huella' => 16384,

    'formatos_huella' => ['ISO_19794_2', 'ANSI_378'],

    'dedos' => [
        'pulgar_derecho', 'indice_derecho', 'medio_derecho', 'anular_derecho', 'menique_derecho',
        'pulgar_izquierdo', 'indice_izquierdo', 'medio_izquierdo', 'anular_izquierdo', 'menique_izquierdo',
    ],

];
