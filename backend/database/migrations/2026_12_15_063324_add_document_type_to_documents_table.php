<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->enum('document_type', ['image', 'pdf', 'word'])->nullable();
            $table->index(['user_id', 'document_type', 'created_at']);
        });

        DB::table('documents')->select(['id', 'encrypted_name'])->chunkById(100, function (Collection $documents): void {
            foreach ($documents as $document) {
                $extension = strtolower(pathinfo(Crypt::decryptString($document->encrypted_name), PATHINFO_EXTENSION));
                $type = match ($extension) {
                    'png','jpg','jpeg','webp' => 'image',
                    'pdf' => 'pdf',
                    'doc','docx' => 'word',
                    default => null,
                };
                DB::table('documents')->where('id', $document->id)->update(['document_type' => $type]);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'document_type', 'created_at']);
            $table->dropColumn('document_type');
        });
    }
};
