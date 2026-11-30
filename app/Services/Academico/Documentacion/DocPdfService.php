<?php

namespace App\Services\Academico\Documentacion;

use App\Models\Academico\Documentacion\DocTipoDocumento;
use App\Models\Academico\Matricula;
use App\Services\DatosALaFechaService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;

/**
 * Servicio DocPdfService
 *
 * Envuelve el contenido ya armado de un documento en una plantilla Blade con el
 * encabezado y el pie institucionales, y lo convierte a PDF.
 *
 * El PDF se produce en el momento en que se solicita y no se almacena: el
 * contenido se vuelve a resolver en cada impresión, así que guardar el archivo
 * solo duplicaría información.
 */
class DocPdfService
{
    public function __construct(private DatosALaFechaService $datosALaFecha) {}

    /**
     * Construye el PDF de un documento ya renderizado.
     *
     * @param  DocTipoDocumento  $tipoDocumento  Tipo del documento.
     * @param  string  $titulo  Título impreso, definido por la plantilla (DocPlantilla::tituloImpreso).
     * @param  string  $contenidoHtml  Contenido con variables y bloques resueltos.
     * @param  Model|null  $entidad  Registro del documento: su sede da dirección y teléfono del encabezado.
     * @return \Barryvdh\DomPDF\PDF
     */
    public function generarPDF(DocTipoDocumento $tipoDocumento, string $titulo, string $contenidoHtml, ?Model $entidad = null)
    {
        $corte = $tipoDocumento->conforma_matricula ? $this->datosALaFecha->corteDe($entidad) : null;

        return $this->numerarPaginas(Pdf::loadView('pdf.documentacion', [
            'tipoDocumento' => $tipoDocumento,
            'titulo' => $titulo,
            'contenido' => $contenidoHtml,
            'instituto' => app(DatosInstitutoService::class)->paraEntidad($entidad, $corte),
            'logoBase64' => $this->logoBase64(),
        ])->setPaper('letter', 'portrait'));
    }

    /**
     * Construye en un solo PDF los documentos que conforman una matrícula.
     *
     * La hoja de matrícula es un documento más (tipo HOJA_MATRICULA) y va primero; cada
     * documento empieza en una página nueva para que se pueda firmar y escanear por separado.
     * El encabezado muestra los datos del instituto que regían el día de la matrícula.
     *
     * @param  array<int, array<string, mixed>>  $documentos  Documentos ya armados (ver DocGeneracionService::generarDocumentosMatricula).
     * @return \Barryvdh\DomPDF\PDF
     */
    public function generarPdfMatricula(Matricula $matricula, array $documentos)
    {
        $corte = $this->datosALaFecha->corteDe($matricula);

        return $this->numerarPaginas(Pdf::loadView('pdf.documentos_matricula', [
            'codigo' => $matricula->codigo,
            'documentos' => $documentos,
            'instituto' => app(DatosInstitutoService::class)->paraEntidad($matricula, $corte),
            'logoBase64' => $this->logoBase64(),
        ])->setPaper('letter', 'portrait'));
    }

    /**
     * Nombre de archivo sugerido para el paquete de documentos de una matrícula.
     */
    public function nombreArchivoMatricula(Matricula $matricula): string
    {
        return 'DOCUMENTOS-'.$matricula->codigo.'.pdf';
    }

    /**
     * Nombre de archivo sugerido para la descarga.
     *
     * Usa el código del tipo y el identificador del registro, que para los
     * documentos de matrícula es su número.
     */
    public function nombreArchivo(DocTipoDocumento $tipoDocumento, ?int $entidadId): string
    {
        return $entidadId
            ? $tipoDocumento->codigo.'-'.$entidadId.'.pdf'
            : $tipoDocumento->codigo.'.pdf';
    }

    /**
     * Logo institucional embebido para el encabezado del PDF. Se usa la versión PNG
     * para fondo claro: dompdf no dibuja bien el SVG (degradados y letras blancas),
     * que salía como una "C" (B18).
     */
    private function logoBase64(): ?string
    {
        $ruta = public_path('images/logo-pdf.png');

        if (! file_exists($ruta)) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode(file_get_contents($ruta));
    }

    /**
     * Escribe "página / total" en el pie de cada página. dompdf no soporta
     * counter(pages) en CSS (salía "1 / 0", B18); el total solo se conoce tras
     * renderizar, así que se dibuja sobre el lienzo con {PAGE_COUNT}.
     *
     * @param  \Barryvdh\DomPDF\PDF  $pdf
     * @return \Barryvdh\DomPDF\PDF
     */
    private function numerarPaginas($pdf)
    {
        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $fuente = $dompdf->getFontMetrics()->getFont('DejaVu Sans');

        // Unidades en puntos (carta = 612 × 792). Margen derecho 50px = 37,5pt; la
        // línea del pie queda a ~52pt del borde inferior.
        $canvas->page_text($canvas->get_width() - 37.5 - 30, $canvas->get_height() - 52, '{PAGE_NUM} / {PAGE_COUNT}', $fuente, 7, [0.47, 0.47, 0.47]);

        return $pdf;
    }
}
