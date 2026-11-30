<?php

use App\Models\Academico\Curso;
use App\Models\Academico\Matricula;
use App\Models\Financiero\Cartera\Cartera;
use App\Models\User;
use App\Services\Academico\Documentacion\Bloques\DocBloqueEstadoCartera;
use App\Services\Academico\Documentacion\Bloques\DocBloqueRecibosPago;
use App\Services\Academico\Documentacion\Bloques\DocBloqueSabanaNotas;

return [

    /*
    |--------------------------------------------------------------------------
    | Datos del instituto
    |--------------------------------------------------------------------------
    |
    | Valores institucionales disponibles como variables globales en cualquier
    | documento (encabezados, pies de página, cláusulas legales) y en el PDF de
    | los recibos. Una sola fuente: se ajustan con INSTITUTO_* en el .env.
    |
    */

    'instituto' => [
        'nombre' => env('INSTITUTO_NOMBRE', 'Centro de Capacitaciones CARMOT'),
        'nit' => env('INSTITUTO_NIT', '1.048.849.874-0'),
        'direccion' => env('INSTITUTO_DIRECCION', ''),
        'telefono' => env('INSTITUTO_TELEFONO', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Estudiantes menores de edad
    |--------------------------------------------------------------------------
    |
    | Un menor de edad (menos de 18 años cumplidos el día de la matrícula) no firma
    | los contratos: los firma su acudiente. `contratante.aclaracion_menor` imprime
    | esta aclaración cuando el estudiante es menor y queda vacía cuando es mayor.
    | El texto definitivo lo redacta el área jurídica; aquí se ajusta sin tocar código.
    | Marcadores: :estudiante, :edad, :acudiente, :tipo_documento, :documento, :parentesco.
    |
    */

    'menores' => [
        'aclaracion' => 'El estudiante :estudiante es menor de edad (:edad años cumplidos a la fecha de la matrícula) '
            .'y por ello no suscribe este documento por sí mismo. Lo suscribe su acudiente :acudiente, '
            .'identificado(a) con :tipo_documento :documento, en calidad de :parentesco.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Entidades asociables a un tipo de documento
    |--------------------------------------------------------------------------
    |
    | Clases Eloquent que pueden ser el origen de datos de un documento.
    | `campos_fecha` lista los atributos válidos para `campo_fecha_referencia`
    | cuando el tipo de documento se ata a una fecha (contratos, pagarés).
    |
    */

    'entidades' => [
        Matricula::class => [
            'nombre' => 'Matrícula',
            'campos_fecha' => ['fecha_matricula', 'fecha_inicio', 'created_at'],
        ],
        Cartera::class => [
            'nombre' => 'Cuota de cartera',
            'campos_fecha' => ['matricula.fecha_matricula', 'fecha_vencimiento', 'created_at'],
        ],
        User::class => [
            'nombre' => 'Estudiante',
            'campos_fecha' => ['created_at'],
        ],
        Curso::class => [
            'nombre' => 'Curso',
            'campos_fecha' => ['created_at'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Catálogo de variables por entidad
    |--------------------------------------------------------------------------
    |
    | Cada clave es la ruta de resolución sobre la entidad (soporta relaciones
    | y accessors con notación de punto). `type` define el formato aplicado al
    | valor. `origen` permite que una variable calculada (p. ej. un valor en
    | letras) lea su dato de otra ruta.
    |
    | Tipos soportados: string, integer, integer_letras, decimal, decimal_letras,
    | money, money_letras, date, date_larga, datetime, boolean.
    |
    | No hay que declarar la versión escrita de un número o una fecha: toda
    | variable `integer`, `decimal`, `money` o `date` ofrece sola su variante
    | `<clave>_letras` (o `<clave>_larga` para fechas); ver
    | DocVariableResolverService::definiciones().
    |
    | Para agregar una variable nueva basta con registrarla aquí; queda
    | disponible para habilitarla en los tipos de documento que la necesiten.
    |
    */

    'variables' => [

        Matricula::class => [
            // Matrícula
            'numero_matricula' => ['label' => 'Número de matrícula', 'type' => 'integer', 'origen' => 'id'],
            'codigo_matricula' => ['label' => 'Código de la matrícula (MAT-2026-045)', 'type' => 'string', 'origen' => 'codigo'],
            'fecha_matricula' => ['label' => 'Fecha de matrícula', 'type' => 'date'],
            'fecha_inicio' => ['label' => 'Fecha de inicio de clases', 'type' => 'date'],
            'observaciones' => ['label' => 'Observaciones de la matrícula', 'type' => 'string'],
            'matriculado_por.name' => ['label' => 'Asesor que realizó la matrícula', 'type' => 'string', 'origen' => 'matriculadoPor.name'],
            'comercial.name' => ['label' => 'Comercial que gestionó la venta', 'type' => 'string'],

            // Estudiante: identificación
            'estudiante.name' => ['label' => 'Nombre completo del estudiante', 'type' => 'string'],
            'estudiante.nombres' => ['label' => 'Nombres del estudiante', 'type' => 'string'],
            'estudiante.apellidos' => ['label' => 'Apellidos del estudiante', 'type' => 'string'],
            'estudiante.primer_nombre' => ['label' => 'Primer nombre del estudiante', 'type' => 'string'],
            'estudiante.segundo_nombre' => ['label' => 'Segundo nombre del estudiante', 'type' => 'string'],
            'estudiante.primer_apellido' => ['label' => 'Primer apellido del estudiante', 'type' => 'string'],
            'estudiante.segundo_apellido' => ['label' => 'Segundo apellido del estudiante', 'type' => 'string'],
            'estudiante.documento' => ['label' => 'Documento del estudiante', 'type' => 'string'],
            'estudiante.email' => ['label' => 'Correo del estudiante', 'type' => 'string'],
            'tipo_identificacion' => ['label' => 'Tipo de identificación (sigla)', 'type' => 'string'],
            'tipo_identificacion_texto' => ['label' => 'Tipo de identificación', 'type' => 'string'],
            'departamento_expedicion' => ['label' => 'Departamento de expedición del documento', 'type' => 'string'],
            'ciudad_expedicion' => ['label' => 'Ciudad de expedición del documento', 'type' => 'string'],
            'expedicion' => ['label' => 'Lugar de expedición del documento', 'type' => 'string'],

            // Estudiante: datos personales
            'fecha_nacimiento' => ['label' => 'Fecha de nacimiento', 'type' => 'date'],
            'genero_texto' => ['label' => 'Género', 'type' => 'string'],
            'estado_civil_texto' => ['label' => 'Estado civil', 'type' => 'string'],
            'grupo_sanguineo' => ['label' => 'Grupo sanguíneo', 'type' => 'string'],
            'rh_texto' => ['label' => 'Factor RH', 'type' => 'string'],
            'tipo_sangre' => ['label' => 'Tipo de sangre', 'type' => 'string'],
            'lugar_origen_texto' => ['label' => 'Lugar de origen', 'type' => 'string'],
            'multiculturalidad' => ['label' => 'Identidad cultural', 'type' => 'string'],
            'desplazado' => ['label' => 'Población desplazada', 'type' => 'boolean'],
            'poblacion_frontera' => ['label' => 'Población de frontera', 'type' => 'boolean'],
            'cabeza_familia' => ['label' => 'Cabeza de familia', 'type' => 'boolean'],
            'reinsertado' => ['label' => 'Población reinsertada', 'type' => 'boolean'],

            // Estudiante: contacto
            'direccion' => ['label' => 'Dirección del estudiante', 'type' => 'string'],
            'celular' => ['label' => 'Celular del estudiante', 'type' => 'string'],
            'telefono' => ['label' => 'Teléfono del estudiante', 'type' => 'string'],

            // Estudiante: información académica, laboral y socioeconómica
            'nivel_educacion_texto' => ['label' => 'Nivel de estudios', 'type' => 'string'],
            'ocupacion' => ['label' => 'Ocupación', 'type' => 'string'],
            'situacion_ocupacional_texto' => ['label' => 'Situación ocupacional', 'type' => 'string'],
            'empresa' => ['label' => 'Empresa donde trabaja', 'type' => 'string'],
            'estrato' => ['label' => 'Estrato socioeconómico', 'type' => 'integer'],
            'conocimiento_curso' => ['label' => 'Tiene conocimiento del curso', 'type' => 'boolean'],
            'como_entero_curso' => ['label' => 'Cómo se enteró del curso', 'type' => 'string'],

            // Estudiante: salud
            'regimen_salud_texto' => ['label' => 'Régimen de salud', 'type' => 'string'],
            'nivel_sisben_texto' => ['label' => 'Nivel del Sisbén', 'type' => 'string'],
            'eps.nombre' => ['label' => 'EPS', 'type' => 'string'],
            'enfermedad_prioritaria' => ['label' => 'Tiene enfermedad de atención prioritaria', 'type' => 'boolean'],
            'enfermedad_detalle' => ['label' => 'Enfermedad de atención prioritaria', 'type' => 'string'],
            'discapacidad' => ['label' => 'Tiene discapacidad', 'type' => 'boolean'],
            'tipo_discapacidad_texto' => ['label' => 'Tipo de discapacidad', 'type' => 'string'],

            // Dotación, contacto de emergencia y consentimientos
            'talla_overol' => ['label' => 'Talla de overol', 'type' => 'string'],
            'talla_botas' => ['label' => 'Talla de botas', 'type' => 'string'],
            'nombre_contacto' => ['label' => 'Nombre del contacto de emergencia', 'type' => 'string'],
            'telefono_contacto' => ['label' => 'Teléfono del contacto de emergencia', 'type' => 'string'],
            'correo_contacto' => ['label' => 'Correo del contacto de emergencia', 'type' => 'string'],
            'aprueba_uso_imagen' => ['label' => 'Aprueba el uso de imagen', 'type' => 'boolean'],

            // Edad y acudiente (estudiantes menores de edad)
            'es_menor' => ['label' => 'Es menor de edad el día de la matrícula', 'type' => 'boolean'],
            'edad' => ['label' => 'Edad del estudiante el día de la matrícula (años cumplidos)', 'type' => 'integer'],
            'acudiente_tipo_identificacion' => ['label' => 'Tipo de identificación del acudiente (sigla)', 'type' => 'string'],
            'acudiente_tipo_identificacion_texto' => ['label' => 'Tipo de identificación del acudiente', 'type' => 'string'],
            'acudiente_documento' => ['label' => 'Documento del acudiente', 'type' => 'string'],
            'acudiente_departamento_expedicion' => ['label' => 'Departamento de expedición del documento del acudiente', 'type' => 'string'],
            'acudiente_ciudad_expedicion' => ['label' => 'Ciudad de expedición del documento del acudiente', 'type' => 'string'],
            'acudiente_expedicion' => ['label' => 'Lugar de expedición del documento del acudiente', 'type' => 'string'],
            'acudiente_parentesco' => ['label' => 'Parentesco del acudiente con el estudiante', 'type' => 'string'],
            'acudiente_direccion' => ['label' => 'Dirección del acudiente', 'type' => 'string'],

            // Contratante: quien firma los contratos (el estudiante si es mayor de edad; su acudiente si es menor)
            'contratante.nombre' => ['label' => 'Contratante: nombre completo', 'type' => 'string'],
            'contratante.documento' => ['label' => 'Contratante: número de documento', 'type' => 'string'],
            'contratante.tipo_identificacion' => ['label' => 'Contratante: tipo de identificación', 'type' => 'string'],
            'contratante.expedicion' => ['label' => 'Contratante: lugar de expedición del documento', 'type' => 'string'],
            'contratante.direccion' => ['label' => 'Contratante: dirección', 'type' => 'string'],
            'contratante.telefono' => ['label' => 'Contratante: teléfono', 'type' => 'string'],
            'contratante.correo' => ['label' => 'Contratante: correo electrónico', 'type' => 'string'],
            'contratante.parentesco' => ['label' => 'Contratante: parentesco con el estudiante (vacío si firma el estudiante)', 'type' => 'string'],
            'contratante.rol' => ['label' => 'Contratante: calidad en que firma (EL ESTUDIANTE / EL ACUDIENTE en representación de…)', 'type' => 'string'],
            'contratante.aclaracion_menor' => ['label' => 'Aclaración de que firma el acudiente por ser menor de edad (vacía si el estudiante es mayor)', 'type' => 'string'],

            // Costos
            'monto' => ['label' => 'Valor total de la matrícula', 'type' => 'money'],
            'valor_cuota' => ['label' => 'Valor de la cuota', 'type' => 'money'],
            'numero_cuotas' => ['label' => 'Número de cuotas', 'type' => 'integer'],
            'dia_pago' => ['label' => 'Día de pago de las cuotas (cada mes)', 'type' => 'integer'],
            'precio_lista.matricula' => ['label' => 'Valor de la matrícula (inscripción)', 'type' => 'money', 'origen' => 'lpPrecioProducto.matricula'],
            'precio_lista.contado' => ['label' => 'Precio de contado del curso', 'type' => 'money', 'origen' => 'lpPrecioProducto.precio_contado'],
            'precio_lista.financiado' => ['label' => 'Valor a financiar (neto de matrícula)', 'type' => 'money', 'origen' => 'lpPrecioProducto.precio_total'],
            'descuentos_texto' => ['label' => 'Descuentos aplicados al matricular', 'type' => 'string'],

            // Curso, ciclo y programación
            'curso.nombre' => ['label' => 'Nombre del curso', 'type' => 'string'],
            'curso.tipo_text' => ['label' => 'Tipo de curso', 'type' => 'string'],
            'curso.duracion' => ['label' => 'Duración del curso (horas)', 'type' => 'decimal'],
            'ciclo.nombre' => ['label' => 'Ciclo', 'type' => 'string'],
            'ciclo.fecha_inicio' => ['label' => 'Fecha de inicio del ciclo', 'type' => 'date'],
            'ciclo.fecha_fin' => ['label' => 'Fecha de finalización del ciclo', 'type' => 'date'],
            'ciclo.duracion_dias' => ['label' => 'Duración del ciclo (días)', 'type' => 'integer'],
            'programacion.nombre' => ['label' => 'Programación', 'type' => 'string'],
            'programacion.jornada_nombre' => ['label' => 'Jornada', 'type' => 'string'],

            // Sede
            'sede.nombre' => ['label' => 'Sede', 'type' => 'string'],
            'sede.direccion' => ['label' => 'Dirección de la sede', 'type' => 'string'],
            'sede.telefono' => ['label' => 'Teléfono de la sede', 'type' => 'string'],
            'sede.email' => ['label' => 'Correo de la sede', 'type' => 'string'],
            'sede.poblacion.nombre' => ['label' => 'Ciudad de la sede', 'type' => 'string'],
        ],

        Cartera::class => [
            'numero_matricula' => ['label' => 'Número de matrícula', 'type' => 'integer', 'origen' => 'matricula.id'],
            'numero_cuota' => ['label' => 'Número de cuota', 'type' => 'integer'],
            'valor' => ['label' => 'Valor de la cuota', 'type' => 'money'],
            'saldo' => ['label' => 'Saldo pendiente', 'type' => 'money'],
            'fecha_vencimiento' => ['label' => 'Fecha de vencimiento', 'type' => 'date'],
            'matricula.dia_pago' => ['label' => 'Día de pago de las cuotas (cada mes)', 'type' => 'integer'],
            'matricula.estudiante.name' => ['label' => 'Nombre completo del estudiante', 'type' => 'string'],
            'matricula.estudiante.documento' => ['label' => 'Documento del estudiante', 'type' => 'string'],
            'matricula.curso.nombre' => ['label' => 'Curso', 'type' => 'string'],
            'matricula.monto' => ['label' => 'Valor total de la matrícula', 'type' => 'money'],
            'sede.nombre' => ['label' => 'Sede', 'type' => 'string'],
        ],

        User::class => [
            'name' => ['label' => 'Nombre completo', 'type' => 'string'],
            'primer_nombre' => ['label' => 'Primer nombre', 'type' => 'string'],
            'segundo_nombre' => ['label' => 'Segundo nombre', 'type' => 'string'],
            'primer_apellido' => ['label' => 'Primer apellido', 'type' => 'string'],
            'segundo_apellido' => ['label' => 'Segundo apellido', 'type' => 'string'],
            'documento' => ['label' => 'Número de documento', 'type' => 'string'],
            'email' => ['label' => 'Correo electrónico', 'type' => 'string'],
        ],

        Curso::class => [
            'nombre' => ['label' => 'Nombre del curso', 'type' => 'string'],
            'duracion' => ['label' => 'Duración (horas)', 'type' => 'decimal'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Catálogo de bloques por entidad
    |--------------------------------------------------------------------------
    |
    | Un bloque es una consulta que se imprime como tabla dentro del documento
    | (`{{ bloque.clave }}`). Cada clase declara las columnas que sabe traer;
    | cuáles se imprimen y en qué orden lo define el administrador en cada
    | versión de la plantilla (tabla doc_plantilla_bloques).
    |
    | Para agregar un bloque nuevo: crear la clase que implemente
    | DocBloqueContract y registrarla aquí bajo la entidad que corresponda.
    |
    */

    'bloques' => [
        Matricula::class => [
            'sabana_notas' => [
                'label' => 'Sábana de notas',
                'descripcion' => 'Una fila por módulo del ciclo, con su nota final.',
                'clase' => DocBloqueSabanaNotas::class,
            ],
            'estado_cartera' => [
                'label' => 'Estado de cartera',
                'descripcion' => 'Una fila por cuota, con valor, abono, saldo y vencimiento.',
                'clase' => DocBloqueEstadoCartera::class,
            ],
            'recibos_pago' => [
                'label' => 'Listado de recibos de pago',
                'descripcion' => 'Una fila por recibo asociado a la matrícula.',
                'clase' => DocBloqueRecibosPago::class,
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Variables globales
    |--------------------------------------------------------------------------
    |
    | Disponibles en todos los tipos de documento, sin importar su entidad.
    | Se resuelven desde el contexto de generación, no desde la entidad.
    |
    */

    'variables_globales' => [
        'documento.fecha' => ['label' => 'Fecha del documento (la de matrícula en los documentos que la conforman; hoy en los demás)', 'type' => 'date'],
        'documento.fecha_larga' => ['label' => 'Fecha de generación (en texto)', 'type' => 'date_larga'],
        'documento.tipo' => ['label' => 'Tipo de documento', 'type' => 'string'],
        'usuario.nombre' => ['label' => 'Usuario que genera el documento', 'type' => 'string'],
        'instituto.nombre' => ['label' => 'Nombre del instituto', 'type' => 'string'],
        'instituto.razon_social' => ['label' => 'Razón social del instituto', 'type' => 'string'],
        'instituto.nit' => ['label' => 'NIT del instituto (con dígito de verificación)', 'type' => 'string'],
        'instituto.dv' => ['label' => 'Dígito de verificación del NIT', 'type' => 'string'],
        'instituto.ciudad' => ['label' => 'Ciudad del instituto', 'type' => 'string'],
        'instituto.direccion' => ['label' => 'Dirección (la de la sede del documento; si no tiene, la del instituto)', 'type' => 'string'],
        'instituto.direccion_principal' => ['label' => 'Dirección del domicilio principal del instituto', 'type' => 'string'],
        'instituto.telefono' => ['label' => 'Teléfono (el de la sede del documento; si no tiene, el del instituto)', 'type' => 'string'],
        'instituto.email' => ['label' => 'Correo electrónico del instituto', 'type' => 'string'],
        'instituto.sitio_web' => ['label' => 'Sitio web del instituto', 'type' => 'string'],
        'instituto.resolucion_numero' => ['label' => 'Número de la resolución de funcionamiento', 'type' => 'string'],
        'instituto.resolucion_fecha' => ['label' => 'Fecha de la resolución de funcionamiento', 'type' => 'date'],
        'instituto.resolucion_entidad' => ['label' => 'Entidad que expidió la resolución', 'type' => 'string'],
    ],
];
