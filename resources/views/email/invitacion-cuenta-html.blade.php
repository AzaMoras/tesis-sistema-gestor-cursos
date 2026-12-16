<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Activa tu cuenta en Aula Verde</title>
</head>
<body style="margin:0;background:#f2f6ef;color:#1e352f;font-family:Manrope,Arial,sans-serif;font-size:16px;line-height:1.5">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f2f6ef">
        <tr><td align="center" style="padding:24px 12px">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background:#fff;border:1px solid #a6c36f;border-radius:12px">
                <tr><td style="background:#1e352f;color:#beef9e;padding:18px 24px;border-radius:12px 12px 0 0;font-size:20px;font-weight:bold">Aula Verde</td></tr>
                <tr><td style="padding:24px">
                    <h1 style="margin:0 0 12px;font-size:26px;line-height:1.2;color:#1e352f">Activa tu cuenta</h1>
                    <p style="margin:0 0 20px">Te invitaron a Aula Verde. Verifica tu correo electrónico y elige la contraseña que usarás para iniciar sesión.</p>
                    <p style="margin:0 0 20px"><a href="{{ $url }}" style="display:inline-block;background:#335145;color:#fff;padding:12px 20px;border-radius:8px;font-weight:bold;text-decoration:underline">Verificar correo y activar cuenta</a></p>
                    <p style="margin:0 0 8px">El enlace vence 12 horas después de su emisión. Si el formulario pide un código, cópialo del siguiente texto.</p>
                    <p style="margin:0 0 16px;font-family:monospace;overflow-wrap:anywhere;word-break:break-all">{{ $codigo }}</p>
                    <p style="margin:0 0 8px">Si el enlace venció, pide otro al administrador que creó tu cuenta.</p>
                    <p style="margin:0">Si no esperabas esta invitación, puedes ignorar este mensaje.</p>
                </td></tr>
            </table>
        </td></tr>
    </table>
</body>
</html>
