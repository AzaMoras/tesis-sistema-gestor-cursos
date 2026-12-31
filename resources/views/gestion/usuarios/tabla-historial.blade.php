<div class="panel-tabla">
    <table aria-label="Operaciones administrativas" role="table">
        <thead><tr role="row"><th scope="col">Fecha y hora</th><th scope="col">Responsable</th><th scope="col">Operación</th><th scope="col">Usuario</th>@if ($mostrarDetalles)<th scope="col">Detalle</th>@endif</tr></thead>
        <tbody>
            @foreach ($registros as $registro)
                <tr role="row">
                    <td role="cell"><span class="panel-columna" aria-hidden="true">Fecha y hora</span><time datetime="{{ $registro['fecha']->toIso8601String() }}">{{ $registro['fecha']->format('d/m/Y H:i') }}</time></td>
                    <td role="cell"><span class="panel-columna" aria-hidden="true">Responsable</span>{{ $registro['actor'] }}</td>
                    <td role="cell"><span class="panel-columna" aria-hidden="true">Operación</span><span class="gestion-estado">{{ $registro['accion'] }}</span></td>
                    <td role="cell"><span class="panel-columna" aria-hidden="true">Usuario</span>{{ $registro['usuario'] }}</td>
                    @if ($mostrarDetalles)
                        <td role="cell"><span class="panel-columna" aria-hidden="true">Detalle</span>
                            @if ($registro['rol'])<p>{{ $registro['rol'] }}</p>@endif
                            @if ($registro['motivo'])<p>{{ $registro['motivo'] }}</p>@endif
                            @if (! $registro['rol'] && ! $registro['motivo'])<span class="text-muted">Sin detalle adicional</span>@endif
                        </td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
