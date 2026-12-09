<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 20)->nullable()->unique()->after('email');
            $table->string('status', 20)->default('active')->index()->after('password');
            $table->string('locale', 5)->default('en')->after('status');
            $table->string('avatar_path')->nullable()->after('locale');
            $table->boolean('must_change_password')->default(false)->after('avatar_path');
            $table->timestamp('last_login_at')->nullable()->after('must_change_password');
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['phone']);
            $table->dropIndex(['status']);
            $table->dropColumn([
                'phone', 'status', 'locale', 'avatar_path',
                'must_change_password', 'last_login_at', 'deleted_at',
            ]);
        });
    }
};
