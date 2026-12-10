<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
</head>
<body style="font-family: -apple-system, Helvetica, Arial, sans-serif; color: #1e293b; margin: 0; padding: 24px; background: #f8fafc;">
    <div style="max-width: 560px; margin: 0 auto; background: #ffffff; border-radius: 16px; padding: 32px; border: 1px solid #e2e8f0;">
        <h2 style="margin-top: 0;">Nueva consulta desde gce.com.py</h2>

        <table cellpadding="8" cellspacing="0" style="width: 100%; border-collapse: collapse;">
            <tr>
                <td style="font-weight: 600; width: 160px; vertical-align: top;">Nombre</td>
                <td>{{ $nombre }}</td>
            </tr>
            <tr>
                <td style="font-weight: 600; vertical-align: top;">Institución / Empresa</td>
                <td>{{ $empresa ?: '—' }}</td>
            </tr>
            <tr>
                <td style="font-weight: 600; vertical-align: top;">Correo electrónico</td>
                <td>{{ $emailRemitente }}</td>
            </tr>
            <tr>
                <td style="font-weight: 600; vertical-align: top;">Tipo de consulta</td>
                <td>{{ $tipoConsulta ?: '—' }}</td>
            </tr>
            <tr>
                <td style="font-weight: 600; vertical-align: top;">Mensaje</td>
                <td style="white-space: pre-line;">{{ $mensaje }}</td>
            </tr>
        </table>
    </div>
</body>
</html>
