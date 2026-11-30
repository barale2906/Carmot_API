{{-- Estilos comunes de los PDF de Documentación (documento suelto y paquete de matrícula). --}}
<style>
    @page { margin: 120px 50px 90px 50px; }

    * { box-sizing: border-box; }
    body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 12px; color: #222; line-height: 1.5; margin: 0; }

    header { position: fixed; top: -95px; left: 0; right: 0; height: 80px;
             border-bottom: 1px solid #ccc; padding-bottom: 6px; }
    header .instituto { font-size: 15px; font-weight: bold; }
    header .datos { font-size: 10px; color: #555; margin-top: 2px; }
    header .logo { float: right; max-height: 52px; }

    footer { position: fixed; bottom: -60px; left: 0; right: 0; height: 45px;
             border-top: 1px solid #ccc; padding-top: 6px; font-size: 9px; color: #777; }
    /* Sin float: en dompdf un float dentro del pie fijo hace que las tablas del
       cuerpo se partan en una página por fila (páginas casi en blanco). */
    /* El número "página / total" lo dibuja DocPdfService::numerarPaginas (dompdf no soporta counter(pages)). */

    .salto { page-break-before: always; }

    .titulo { text-align: center; font-size: 15px; font-weight: bold;
              text-transform: uppercase; margin-bottom: 18px; }

    .contenido table { width: 100%; border-collapse: collapse; }
    .contenido table td, .contenido table th { border: 1px solid #ddd; padding: 5px 6px; }
    .contenido img { max-width: 100%; }
    .contenido h1 { font-size: 16px; }
    .contenido h2 { font-size: 14px; }
    .contenido h3 { font-size: 13px; }
    .bloque-tabla { margin: 10px 0; font-size: 11px; }
    .bloque-tabla thead th { background: #f0f0f0; text-align: left; }
    .bloque-tabla tfoot th { background: #f7f7f7; text-align: left; }
    .bloque-vacio { color: #777; font-style: italic; }

    /* Hoja de matrícula y demás documentos en tablas (dompdf: sin flex/grid; dentro de las celdas solo
       elementos en línea separados con <br>, porque los de bloque repiten páginas en blanco con
       encabezado y pie fijos). El prefijo .contenido gana a las reglas genéricas de las tablas. */
    .contenido table.hoja-cabecera, .contenido table.hoja-campos, .contenido table.hoja-firmas { width: 100%; border-collapse: collapse; }
    .contenido .hoja-cabecera td { vertical-align: top; padding: 0 0 6px 0; border: 0; }
    .contenido .hoja-cabecera .derecha { text-align: right; }
    .hoja-codigo { font-size: 13px; font-weight: bold; color: #213360; }
    .hoja-sub { font-size: 10px; color: #555; }
    .contenido .hoja-seccion { margin-top: 6px; padding: 2px 0; font-size: 10px; font-weight: bold;
                               text-transform: uppercase; color: #213360; border-bottom: 1px solid #213360; }
    .contenido .hoja-campos td { width: 25%; vertical-align: top; padding: 2px 4px; font-size: 10px;
                                 border: 0; border-bottom: 1px solid #eee; }
    .contenido .hoja-campos td span { font-size: 8px; color: #777; }
    .contenido .hoja-campos.resaltado td { background: #eef3fb; }
    .contenido .hoja-firmas { margin-top: 10px; page-break-inside: avoid; }
    .contenido .hoja-firmas td { vertical-align: bottom; padding: 0 6px; border: 0; }
    .contenido .hoja-firmas .caja { width: 72px; height: 94px; border: 1px solid #ccc; padding: 0; }
    .contenido .hoja-firmas .rotulo { font-size: 9px; padding-top: 2px; }
    .contenido .hoja-firmas .firma { width: 32%; border-top: 1px solid #555; padding-top: 3px; font-size: 10px; vertical-align: top; }
    .contenido .hoja-firmas .firma span { font-size: 9px; color: #777; }
</style>
