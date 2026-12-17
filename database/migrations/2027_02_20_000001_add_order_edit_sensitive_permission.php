<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * « Changer le client ou l'activité d'une course » : nouvelle autorisation, donnée à l'administrateur seulement
 * (les autres rôles la reçoivent à la demande, dans Utilisateurs et rôles).
 */
return new class extends Migration
{
    public function up(): void
    {
        $new = PermissionModel::findOrCreate('orders.edit_sensitive', 'web');
        foreach (DB::table('roles')->where('name', 'admin')->where('guard_name', 'web')->pluck('id') as $roleId) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $new->id, 'role_id' => $roleId]);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Rien à retirer : l'autorisation reste inoffensive si l'on revient à la version précédente
    }
};
