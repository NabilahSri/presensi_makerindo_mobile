<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'face_embedding')) {
                $table->text('face_embedding')->nullable()->after('profile_photo_path');
            }
            if (! Schema::hasColumn('users', 'face_reference_photo_path')) {
                $table->string('face_reference_photo_path')->nullable()->after('face_embedding');
            }
            if (! Schema::hasColumn('users', 'face_registered_at')) {
                $table->timestamp('face_registered_at')->nullable()->after('face_reference_photo_path');
            }
            if (! Schema::hasColumn('users', 'face_model_version')) {
                $table->string('face_model_version', 64)->nullable()->after('face_registered_at');
            }
        });

        Schema::table('attendances', function (Blueprint $table) {
            if (! Schema::hasColumn('attendances', 'face_match_score')) {
                $table->decimal('face_match_score', 5, 4)->nullable()->after('face_image_path');
            }
            if (! Schema::hasColumn('attendances', 'checkout_face_match_score')) {
                $table->decimal('checkout_face_match_score', 5, 4)->nullable()->after('checkout_face_image_path');
            }
            if (! Schema::hasColumn('attendances', 'liveness_verified')) {
                $table->boolean('liveness_verified')->default(false)->after('face_match_score');
            }
            if (! Schema::hasColumn('attendances', 'checkout_liveness_verified')) {
                $table->boolean('checkout_liveness_verified')->default(false)->after('checkout_face_match_score');
            }
            if (! Schema::hasColumn('attendances', 'liveness_metadata')) {
                $table->json('liveness_metadata')->nullable()->after('checkout_liveness_verified');
            }
            if (! Schema::hasColumn('attendances', 'gps_accuracy')) {
                $table->decimal('gps_accuracy', 8, 2)->nullable()->after('longitude');
            }
            if (! Schema::hasColumn('attendances', 'checkout_gps_accuracy')) {
                $table->decimal('checkout_gps_accuracy', 8, 2)->nullable()->after('checkout_longitude');
            }
            if (! Schema::hasColumn('attendances', 'location_security_flags')) {
                $table->json('location_security_flags')->nullable()->after('liveness_metadata');
            }
        });

        if (! Schema::hasTable('face_verification_challenges')) {
            Schema::create('face_verification_challenges', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('token', 80)->unique();
                $table->string('purpose', 32);
                $table->json('challenges');
                $table->timestamp('expires_at');
                $table->timestamp('used_at')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'purpose', 'expires_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('face_verification_challenges');

        Schema::table('attendances', function (Blueprint $table) {
            foreach ([
                'face_match_score',
                'checkout_face_match_score',
                'liveness_verified',
                'checkout_liveness_verified',
                'liveness_metadata',
                'gps_accuracy',
                'checkout_gps_accuracy',
                'location_security_flags',
            ] as $col) {
                if (Schema::hasColumn('attendances', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('users', function (Blueprint $table) {
            foreach ([
                'face_embedding',
                'face_reference_photo_path',
                'face_registered_at',
                'face_model_version',
            ] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
