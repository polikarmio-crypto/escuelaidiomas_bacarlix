<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Comprobante Oficial de Pago - {{ $pago['numero_recibo'] ?? 'N/A' }}</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 12px; color: #181c19; margin: 24px; }
        .tricolor { height: 5px; width: 100%; background: linear-gradient(90deg, #D52B1E 0%, #D52B1E 33%, #F9E300 33%, #F9E300 66%, #007934 66%, #007934 100%); margin-bottom: 14px; }
        .header { border-bottom: 2px solid #1b3b2b; padding-bottom: 10px; margin-bottom: 16px; }
        .header h1 { font-size: 16px; margin: 0; color: #1b3b2b; text-transform: uppercase; }
        .header p { margin: 3px 0 0; font-size: 11px; color: #4b524e; }
        .badge-beca { display: inline-block; padding: 3px 8px; background: #fef3c7; border: 1px solid #d97706; color: #92400e; font-weight: bold; font-size: 11px; border-radius: 3px; }
        .badge-pagado { display: inline-block; padding: 3px 8px; background: #dcfce7; border: 1px solid #16a34a; color: #166534; font-weight: bold; font-size: 11px; border-radius: 3px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #d4d4d0; padding: 8px 10px; text-align: left; }
        th { background-color: #f4f3ef; width: 38%; font-weight: bold; text-transform: uppercase; font-size: 11px; }
        .monto-destacado { font-size: 14px; font-weight: bold; color: #166534; }
        .firmas { margin-top: 42px; width: 100%; }
        .firmas td { border: none; text-align: center; padding-top: 28px; width: 50%; }
        .linea { border-top: 1px solid #333; width: 80%; margin: 0 auto 4px; }
    </style>
</head>
<body>
    <div class="tricolor"></div>
    <div class="header">
        <p>COMANDO DE INSTITUTOS MILITARES · CEDMIL · SACA</p>
        <h1>Escuela de Idiomas del Ejército de Bolivia</h1>
        <p>COMPROBANTE OFICIAL DE PAGO Y RECAUDACIÓN · Emitido: {{ $meta['fecha_emision'] ?? date('d/m/Y H:i:s') }}</p>
    </div>

    <table>
        <tr>
            <th>N° de Recibo Oficial</th>
            <td><strong>{{ $pago['numero_recibo'] ?? 'N/A' }}</strong></td>
        </tr>
        <tr>
            <th>Código Institucional (EIE)</th>
            <td>{{ $pago['codigo_eie'] ?? 'N/A' }}</td>
        </tr>
        <tr>
            <th>Estudiante / Titular</th>
            <td>{{ $pago['estudiante'] ?? 'N/A' }}</td>
        </tr>
        <tr>
            <th>Concepto Arancelario</th>
            <td>{{ $pago['concepto'] ?? 'N/A' }}</td>
        </tr>
        <tr>
            <th>Ventanilla / Caja</th>
            <td>{{ $pago['caja'] ?? 'N/A' }}</td>
        </tr>
        <tr>
            <th>N° Ficha de Atención</th>
            <td>{{ $pago['numero_ficha'] ?? 'N/A' }}</td>
        </tr>
        <tr>
            <th>Método de Pago</th>
            <td>{{ $pago['metodo_pago'] ?? 'N/A' }}</td>
        </tr>
        <tr>
            <th>Estado de Transacción</th>
            <td>
                @if (!empty($pago['es_beca_exenta']))
                    <span class="badge-beca">EXENTO · BECA 100%</span>
                @else
                    <span class="badge-pagado">{{ $pago['estado_pago'] ?? 'PAGADO' }}</span>
                @endif
            </td>
        </tr>
        <tr>
            <th>Importe Total</th>
            <td class="monto-destacado">
                @if (!empty($pago['es_beca_exenta']) || (float) ($pago['monto_pago'] ?? 0) <= 0)
                    Bs. 0.00 (Beca 100% Exenta)
                @else
                    Bs. {{ number_format((float) $pago['monto_pago'], 2, '.', '') }}
                @endif
            </td>
        </tr>
        <tr>
            <th>Observación / Glosa</th>
            <td>{{ !empty(trim((string) ($pago['observacion_pago'] ?? ''))) ? $pago['observacion_pago'] : 'Sin observación' }}</td>
        </tr>
        <tr>
            <th>Fecha y Hora de Operación</th>
            <td>{{ $pago['fecha'] ?? 'N/A' }}</td>
        </tr>
    </table>

    <table class="firmas">
        <tr>
            <td>
                <div class="linea"></div>
                <strong>Tesorería y Recaudaciones EIE</strong><br>
                <span>Recibí Conforme</span>
            </td>
            <td>
                <div class="linea"></div>
                <strong>{{ $pago['estudiante'] ?? 'Interesado' }}</strong><br>
                <span>Entregué Conforme</span>
            </td>
        </tr>
    </table>
</body>
</html>
