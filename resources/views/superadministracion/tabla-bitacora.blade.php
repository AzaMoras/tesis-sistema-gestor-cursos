@if ($actividad->isEmpty())
    <p class="panel-tarjeta panel-vacio">No hay operaciones para mostrar.</p>
@else
    <div class="panel-tabla">
        <table aria-label="Operaciones registradas" role="table">
            <thead>
                <tr role="row">
                    <th scope="col">Operación</th><th scope="col">Fecha</th><th scope="col">Ámbito</th><th scope="col">Responsable</th>
                    @if ($conDetalles)<th scope="col">Referencia</th>@endif
                </tr>
            </thead>
            <tbody>
                @foreach ($actividad as $registro)
                    <tr role="row">
                        <td role="cell" class="panel-celda-identidad">
                            <strong>{{ \App\Services\ConsultaAdministracionGlobal::OPERACIONES[$registro->accion] ?? $registro->accion }}</strong>
                            @if ($conDetalles && str_starts_with($registro->accion, 'superadministracion.') && is_string($registro->detalles_json['motivo'] ?? null))
                                <details class="panel-motivo"><summary>Ver motivo</summary><p>{{ $registro->detalles_json['motivo'] }}</p></details>
                            @endif
                        </td>
                        <td role="cell"><span class="panel-columna" aria-hidden="true">Fecha</span><time datetime="{{ $registro->fecha_accion->toIso8601String() }}">{{ $registro->fecha_accion->copy()->setTimezone(\App\Services\ConsultaAdministracionInstitucional::ZONA_HISTORIAL)->format('d/m/Y H:i') }}</time></td>
                        <td role="cell"><span class="panel-columna" aria-hidden="true">Ámbito</span>{{ $registro->institucion?->nombre ?? 'Global' }}</td>
                        <td role="cell"><span class="panel-columna" aria-hidden="true">Responsable</span>{{ $registro->usuario?->name ?? 'Sistema' }}</td>
                        @if ($conDetalles)
                            <td role="cell"><span class="panel-columna" aria-hidden="true">Referencia</span>{{ $registro->entidad }} #{{ $registro->registro_id }}</td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
