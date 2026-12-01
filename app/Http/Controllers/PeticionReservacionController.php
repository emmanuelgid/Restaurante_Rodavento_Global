<?php

namespace App\Http\Controllers;

use App\Models\{Cliente, Reservacion, Sucursal, Bitacora};
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PeticionReservacionController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'sucursal_id' => 'nullable|exists:sucursal,id',
            'nombre_completo' => 'required|string|max:150',
            'correo' => 'nullable|email|max:150',
            'telefono' => 'required|string|max:30',
            'fecha_hora_inicio' => 'required|date|after:now',
            'cantidad_personas' => 'required|integer|min:1|max:50',
            'notas' => 'nullable|string|max:1000',
        ]);

        return DB::transaction(function () use ($data) {
            $partes = preg_split('/\s+/', trim($data['nombre_completo']), 2);
            $nombres = $partes[0] ?? $data['nombre_completo'];
            $apellidos = $partes[1] ?? '';

            // Buscar cliente existente por correo o teléfono
            $cliente = Cliente::query()
                ->when(!empty($data['correo']), fn ($q) => $q->where('correo', $data['correo']))
                ->when(empty($data['correo']), fn ($q) => $q->where('telefono', $data['telefono']))
                ->first();

            if (!$cliente) {
                $cliente = Cliente::create([
                    'nombres' => $nombres,
                    'apellidos' => $apellidos,
                    'telefono' => $data['telefono'],
                    'correo' => $data['correo'] ?? null,
                    'fecha_alta' => Carbon::now(),
                    'sucursal_alta_id' => $data['sucursal_id'] ?: null,
                    'nivel_lealtad_id' => 1,
                    'puntos_saldo' => 0,
                    'puntos_acumulados' => 0,
                    'tratamiento_bloqueado' => false,
                    'activo' => true,
                ]);
            }

            $inicio = Carbon::parse($data['fecha_hora_inicio']);
            $fin = $inicio->copy()->addHours(2);

            $sucursalNombre = 'Por definir';
            if (!empty($data['sucursal_id'])) {
                $sucursal = Sucursal::find($data['sucursal_id']);
                if ($sucursal) {
                    $sucursalNombre = $sucursal->nombre;
                }
            }

            $notaFinal = "[PETICIÓN WEB · Sucursal: {$sucursalNombre} · Tel: {$data['telefono']}]";
            if (!empty($data['notas'])) {
                $notaFinal .= ' ' . trim($data['notas']);
            }

            $reservacion = Reservacion::create([
                'cliente_id' => $cliente->id,
                'fecha_hora_inicio' => $inicio,
                'fecha_hora_final' => $fin,
                'cantidad_personas' => (int) $data['cantidad_personas'],
                'estatus' => 'pendiente',
                'notas' => $notaFinal,
            ]);

            Bitacora::create([
                'usuario_id' => null,
                'accion' => 'RES_WEB',
                'registro_id' => "RES_{$reservacion->id}",
                'fecha_hora' => Carbon::now(),
            ]);

            return redirect()
                ->to(url('/#inicio'))
                ->with('peticion_exito', "Petición de reservación #RES-{$reservacion->id} enviada. Nuestro equipo te contactará para confirmar tu mesa.");
        });
    }
}
