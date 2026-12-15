<tr data-pasajero-id="{{ $comanda->pasajero_id }}">
    <td class="text-right">{{ $comanda->id }}</td>
    <td data-order="{{ $comanda->fecha }}">{{ \Carbon\Carbon::parse($comanda->fecha)->format('d/m/Y H:i') }}</td>
    <td>{{ $comanda->habitacion }}</td>
    <td>{{ $comanda->puntoVenta }}</td>
    <td>{{ $comanda->pasajero }}</td>
    <td>{{ $comanda->articulo }}</td>
    <td class="text-right">{{ $comanda->cantidad }}</td>
    <td class="text-right" data-order="{{ $comanda->precio }}">{{ number_format($comanda->precio, 2, '.', ',') }}</td>
    <td class="text-right" data-order="{{ $comanda->total }}">{{ number_format($comanda->total, 2, '.', ',') }}</td>
    <td>{{ $comanda->moza }}</td>
    <td>{{ $comanda->estado }}</td>
    <td>{{ $comanda->observacion }}</td>
    <td>{{ $comanda->usuario }}</td>
</tr>
