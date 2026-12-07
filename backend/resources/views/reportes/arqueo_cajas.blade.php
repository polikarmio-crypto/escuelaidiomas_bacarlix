<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de Arqueo y Recaudaciones - EIE</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 11px; color: #181c19; margin: 20px; }
        .tricolor { height: 5px; width: 100%; background: linear-gradient(90deg, #D52B1E 0%, #D52B1E 33%, #F9E300 33%, #F9E300 66%, #007934 66%, #007934 100%); margin-bottom: 12px; }
        .header { border-bottom: 2px solid #1b3b2b; padding-bottom: 8px; margin-bottom: 12px; }
        .header h1 { font-size: 15px; margin: 0; color: #1b3b2b; text-transform: uppercase; }
        .header p { margin: 2px 0 0; font-size: 10px; color: #4b524e; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .summary td { border: 1px solid #d4d4d0; background: #f4f3ef; padding: 6px 8px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th, table.data td { border: 1px solid #d4d4d0; padding: 5px 6px; }
        table.data th { background-color: #eae8e1; font-size: 10px; text-transform: uppercase; text-align: left; }
        .text-right { text-align: right; }
        .badge-beca { display: inline-block; padding: 2px 5px; background: #fef3c7; border: 1px solid #d97706; color: #92400e; font-weight: bold; font-size: 9px; border-radius: 2px; }
        .badge-pagado { display: inline-block; padding: 2px 5px; background: #dcfce7; border: 1px solid #16a34a; color: #166534; font-weight: bold; font-size: 9px; border-radius: 2px; }
    </style>
</head>
<body>
    <div class="tricolor"></div>
    <div class="header">
        <p>COMANDO DE INSTITUTOS MILITARES · CEDMIL · SACA</p>
        <h1>{{ $meta['titulo'] ?? 'REPORTE DE ARQUEO Y RECAUDACIONES' }}</h1>
        <p>{{ $meta['subtitulo'] ?? '' }} · Código: {{ $meta['codigo_doc'] ?? 'ARQ-CAJ' }} · Emitido: {{ $meta['fecha_emision'] ?? date('d/m/Y H:i:s') }}</p>
    </div>

    <table class="summary">
        <tr>
            @foreach ($resumen as $item)
                <td>
                    <strong>{{ $item['label'] }}:</strong> {{ $item['valor'] }}
                </td>
            @endforeach
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>#</th>
                <th>Recibo</th>
                <th>Fecha</th>
                <th>Estudiante (Código EIE)</th>
                <th>Concepto</th>
                <th>Método</th>
                <th>Estado</th>
                <th>Observación</th>
                <th class="text-right">Importe</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($filas as $fila)
                <tr>
                    <td>{{ $fila['nro'] }}</td>
                    <td>{{ $fila['numero_recibo'] ?? 'N/A' }}</td>
                    <td>{{ $fila['fecha'] ?? 'N/A' }}</td>
                    <td>{{ $fila['estudiante'] ?? 'N/A' }} ({{ $fila['codigo_eie'] ?? 'N/A' }})</td>
                    <td>{{ $fila['concepto'] ?? 'N/A' }}</td>
                    <td>{{ $fila['metodo_pago'] ?? 'N/A' }}</td>
                    <td>
                        @if (!empty($fila['es_beca_exenta']))
                            <span class="badge-beca">BECA 100% EXENTA</span>
                        @else
                            <span class="badge-pagado">{{ $fila['estado_pago'] ?? 'PAGADO' }}</span>
                        @endif
                    </td>
                    <td>{{ !empty(trim((string) ($fila['observacion_pago'] ?? ''))) ? $fila['observacion_pago'] : 'Sin observación' }}</td>
                    <td class="text-right">
                        @if (!empty($fila['es_beca_exenta']) || (float) ($fila['monto_bs'] ?? 0) <= 0)
                            <strong>Bs. 0.00 (Beca 100% Exenta)</strong>
                        @else
                            <strong>Bs. {{ number_format((float) $fila['monto_bs'], 2, '.', '') }}</strong>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" style="text-align: center; padding: 14px;">Sin transacciones registradas.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
