<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Datos de prueba SOLO para desarrollo local: php artisan db:seed --class=DesarrolloSeeder
 * Usuarios: admin y 101–106 (grupos 1 y 2), todos con la contraseña «desarrollo123».
 * No se ejecuta en Wasmer (la migración de producción no usa --seed).
 */
class DesarrolloSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }
        $hash = password_hash('desarrollo123', PASSWORD_BCRYPT);
        $fila = fn (int $id, string $user, string $nombre, ?int $grupo, array $roles, string $cat = 'Policía') => [
            'id' => $id, 'username' => $user, 'password' => $hash, 'nombre' => $nombre, 'numero_interno' => $user, 'categoria' => $cat,
            'roles' => json_encode($roles), 'grupo' => $grupo, 'activo' => true, 'eliminado' => false, 'dias_compensacion' => 3, 'actualizado_en' => now(),
        ];
        DB::table('policias')->upsert([
            $fila(1, 'admin', 'Administrador', null, ['ROLE_POLICIA', 'ROLE_ADMIN'], 'Subinspector'),
            $fila(2, '101', 'Agente 101', 1, ['ROLE_POLICIA', 'ROLE_SUPERVISOR']),
            $fila(3, '102', 'Agente 102', 1, ['ROLE_POLICIA']),
            $fila(4, '103', 'Agente 103', 1, ['ROLE_POLICIA']),
            $fila(5, '104', 'Agente 104', 2, ['ROLE_POLICIA']),
            $fila(6, '105', 'Agente 105', 2, ['ROLE_POLICIA']),
            $fila(7, '106', 'Agente 106', 2, ['ROLE_POLICIA']),
        ], ['id']);
        DB::table('policias')->whereIn('id', [3, 4])->update(['depende_de_id' => 2]);
    }
}
