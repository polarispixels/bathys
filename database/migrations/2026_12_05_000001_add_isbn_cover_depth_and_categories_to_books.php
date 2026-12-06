<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Only adds: the books already stored keep every value and get no ISBN, no
 * cover, and depth 0, which is what they have in the domain.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table): void {
            // A unique index lets many rows have no ISBN but refuses a repeat.
            $table->string('isbn', 13)->nullable()->unique();
            $table->text('cover_url')->nullable();
            $table->smallInteger('depth')->default(0);
        });

        // A backstop: the domain already limits depth to 0 through 5.
        DB::statement('ALTER TABLE books ADD CONSTRAINT books_depth_between_0_and_5 CHECK (depth BETWEEN 0 AND 5)');

        Schema::create('book_category', function (Blueprint $table): void {
            $table->foreignUuid('book_id')->constrained('books')->cascadeOnDelete();
            $table->foreignUuid('category_id')->constrained('categories')->cascadeOnDelete();
            $table->primary(['book_id', 'category_id']);
            // The primary key starts with book_id, so this serves deletes from categories.
            $table->index('category_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_category');

        Schema::table('books', function (Blueprint $table): void {
            $table->dropColumn(['isbn', 'cover_url', 'depth']);
        });
    }
};
