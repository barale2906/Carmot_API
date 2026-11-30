<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    @include('pdf.partials.documentacion_estilos')
</head>
<body>

@include('pdf.partials.documentacion_encabezado')

<footer>
    <span class="numero">Matrícula {{ $codigo }} · Impreso el {{ now()->format('d/m/Y') }}</span>
</footer>

@foreach ($documentos as $documento)
    <div @class(['salto' => ! $loop->first])>
        <div class="titulo">{{ $documento['titulo'] }}</div>

        {{-- El contenido llega con las variables y los bloques ya resueltos y escapados. --}}
        <div class="contenido">
            {!! $documento['contenido'] !!}
        </div>
    </div>
@endforeach

</body>
</html>
