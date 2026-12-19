@extends('layouts.sitio-publico')

@section('titulo', 'Aviso de privacidad')

@section('contenido')
    @php
        $responsable = trim((string) config('institucional.responsable.nombre'));
        $domicilio = trim((string) config('institucional.responsable.domicilio'));
        $canal = trim((string) config('institucional.contacto.canal_privacidad'));
        $actualizado = trim((string) config('institucional.privacidad.actualizado'));
    @endphp
    <article class="container section-space aviso-privacidad" aria-labelledby="privacidad-titulo">
        <header class="section-heading">
            <h1 id="privacidad-titulo">Aviso de privacidad</h1>
            <p>Aula Verde es un proyecto académico para gestionar cursos e inscripciones de capacitación 100 % virtual. Este aviso explica qué datos personales trata la plataforma, para qué los usa y cómo puedes ejercer tus derechos.</p>
            @if ($actualizado !== '')
                <p>Última actualización: {{ $actualizado }}.</p>
            @endif
        </header>

        <section aria-labelledby="privacidad-responsable">
            <h2 id="privacidad-responsable">Responsable del tratamiento</h2>
            <p>{{ $responsable }}, con domicilio en {{ $domicilio }}, es responsable del tratamiento de los datos personales que se recaban en esta plataforma.</p>
        </section>

        <section aria-labelledby="privacidad-datos">
            <h2 id="privacidad-datos">Datos personales que se tratan</h2>
            <ul>
                <li>Identificación y contacto: nombre y correo electrónico.</li>
                <li>Acceso: contraseña, que se guarda únicamente como resumen criptográfico (hash) y nunca en texto legible.</li>
                <li>Seguridad: dirección IP, navegador utilizado y fecha de las sesiones y de las operaciones registradas en la bitácora.</li>
                <li>Trayectoria académica: inscripciones, lista de espera, entregas, calificaciones, asistencia a sesiones virtuales y constancias internas.</li>
                <li>Cuando un curso lo solicita: evidencias de requisitos de ingreso y referencias o comprobantes de pagos administrativos.</li>
            </ul>
            <p>La plataforma no solicita datos personales sensibles. El registro general no exige INE ni CURP. Te pedimos no incluir datos sensibles en las evidencias o archivos que entregues.</p>
        </section>

        <section aria-labelledby="privacidad-finalidades">
            <h2 id="privacidad-finalidades">Finalidades del tratamiento</h2>
            <p>Los datos se utilizan para las siguientes finalidades, necesarias para prestar el servicio:</p>
            <ul>
                <li>Crear y administrar tu cuenta, verificar tu correo y recuperar tu contraseña.</li>
                <li>Gestionar inscripciones, cupos, lista de espera, requisitos y pagos administrativos.</li>
                <li>Dar acceso al aula virtual, registrar el avance académico y emitir constancias internas.</li>
                <li>Enviar avisos relacionados con tu cuenta y tus cursos.</li>
                <li>Proteger la plataforma, prevenir accesos no autorizados y conservar el historial de operaciones.</li>
            </ul>
            <p>No se usan datos personales para mercadotecnia, publicidad ni prospección comercial, por lo que no existen finalidades que requieran un consentimiento adicional.</p>
        </section>

        <section aria-labelledby="privacidad-terceros">
            <h2 id="privacidad-terceros">Proveedores y transferencias</h2>
            <p>Los proveedores de hospedaje y de envío de correo transaccional tratan los datos solo para prestar esos servicios a nombre del responsable. No se venden ni se transfieren datos personales a terceros para fines propios de ellos, salvo los casos que exija la ley.</p>
        </section>

        <section aria-labelledby="privacidad-cookies">
            <h2 id="privacidad-cookies">Cookies y almacenamiento local</h2>
            <p>La plataforma utiliza cookies técnicas indispensables para mantener la sesión y proteger los formularios. El navegador también guarda tu preferencia de modo claro u oscuro. No se utilizan cookies de publicidad ni de seguimiento.</p>
        </section>

        <section aria-labelledby="privacidad-derechos">
            <h2 id="privacidad-derechos">Derechos ARCO y opciones para limitar el uso</h2>
            <p>Puedes solicitar el acceso, la rectificación, la cancelación u oposición al tratamiento de tus datos (derechos ARCO), así como revocar tu consentimiento o limitar el uso y la divulgación de tus datos, mediante: {{ $canal }}.</p>
            <p>La solicitud debe incluir tu nombre, el correo de tu cuenta, la descripción clara del derecho que deseas ejercer y, para una rectificación, la corrección solicitada. El responsable comunicará su respuesta en un plazo máximo de veinte días a partir de la recepción. Si resulta procedente, la hará efectiva dentro de los quince días siguientes. Para entregar datos en ejercicio del derecho de acceso se verificará tu identidad.</p>
            <p>Si consideras que tu derecho a la protección de datos personales ha sido vulnerado, puedes acudir ante la Secretaría Anticorrupción y Buen Gobierno.</p>
        </section>

        <section aria-labelledby="privacidad-cambios">
            <h2 id="privacidad-cambios">Cambios al aviso de privacidad</h2>
            <p>Cualquier modificación se publicará en esta página con su fecha de actualización.</p>
        </section>

        <a class="btn btn-outline" href="{{ route('inicio') }}">Volver al inicio</a>
    </article>
@endsection
