<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 32)->nullable()->after('email');
            $table->string('organization', 120)->nullable()->after('phone');
            $table->string('licence_reference', 64)->nullable()->after('organization');
            $table->string('timezone', 64)->default('Africa/Nairobi')->after('licence_reference');
            $table->boolean('email_notifications')->default(true)->after('timezone');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'phone',
                'organization',
                'licence_reference',
                'timezone',
                'email_notifications',
            ]);
        });
    }
};
