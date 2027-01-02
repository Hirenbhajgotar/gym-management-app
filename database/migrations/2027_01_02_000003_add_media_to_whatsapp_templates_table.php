<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_templates', function (Blueprint $table): void {
            $table->string('media_path')->nullable()->after('provider_metadata');
            $table->string('media_filename')->nullable()->after('media_path');
            $table->string('media_mime')->nullable()->after('media_filename');
            $table->unsignedBigInteger('media_size')->nullable()->after('media_mime');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_templates', function (Blueprint $table): void {
            $table->dropColumn(['media_path', 'media_filename', 'media_mime', 'media_size']);
        });
    }
};
