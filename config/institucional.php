<?php

$texto = static fn (string $clave): ?string => ($valor = trim((string) env($clave, ''))) === '' ? null : $valor;

$responsable = [
    'nombre' => $texto('INSTITUCIONAL_RESPONSABLE_NOMBRE'),
    'domicilio' => $texto('INSTITUCIONAL_RESPONSABLE_DOMICILIO'),
];

$contacto = [
    'correo' => $texto('INSTITUCIONAL_CONTACTO_CORREO'),
    'telefono' => $texto('INSTITUCIONAL_CONTACTO_TELEFONO'),
    'horario' => $texto('INSTITUCIONAL_CONTACTO_HORARIO'),
    'zona_horaria' => $texto('INSTITUCIONAL_CONTACTO_ZONA_HORARIA'),
    'canal_privacidad' => $texto('INSTITUCIONAL_CANAL_PRIVACIDAD'),
];

return [
    'responsable' => $responsable,

    'contacto' => $contacto,

    'privacidad' => [
        // El aviso solo se publica si se solicita expresamente y existen los datos
        // que exige el articulo 15 de la LFPDPPP: identidad, domicilio y medio ARCO.
        'habilitado' => env('INSTITUCIONAL_PRIVACIDAD_HABILITADO', false) === true
            && $responsable['nombre'] !== null
            && $responsable['domicilio'] !== null
            && $contacto['canal_privacidad'] !== null,
        'actualizado' => $texto('INSTITUCIONAL_PRIVACIDAD_ACTUALIZADO'),
    ],
];
