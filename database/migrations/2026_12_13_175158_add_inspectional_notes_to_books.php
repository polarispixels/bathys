<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Only adds: every book stored keeps every value and starts with no inspectional
 * notes. The 10,000-character limit is the domain's (InspectionalNotes); the column is text.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table): void {
            $table->text('inspectional_notes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('books', function (Blueprint $table): void {
            $table->dropColumn('inspectional_notes');
        });
    }
};
