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
        Schema::table('roles', function (Blueprint $table) {
            $table->boolean('is_system')->default(false)->after('guard_name');
            $table->string('label_en')->nullable()->after('is_system');
            $table->string('label_bn')->nullable()->after('label_en');
            $table->string('description')->nullable()->after('label_bn');
        });

        Schema::table('permissions', function (Blueprint $table) {
            $table->string('module', 40)->nullable()->index()->after('guard_name');
            $table->string('submodule', 40)->nullable()->after('module');
            $table->string('action', 40)->nullable()->after('submodule');
            $table->string('label_en')->nullable()->after('action');
            $table->string('label_bn')->nullable()->after('label_en');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('permissions', function (Blueprint $table) {
            $table->dropIndex(['module']);
            $table->dropColumn(['module', 'submodule', 'action', 'label_en', 'label_bn']);
        });

        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn(['is_system', 'label_en', 'label_bn', 'description']);
        });
    }
};
