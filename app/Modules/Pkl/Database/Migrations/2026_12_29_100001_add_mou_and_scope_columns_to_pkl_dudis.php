<?php

use App\Modules\Pkl\Models\PklDudi;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pkl_dudis')) {
            Schema::table('pkl_dudis', function (Blueprint $table) {
                if (! Schema::hasColumn('pkl_dudis', 'ruang_lingkup')) {
                    $table->json('ruang_lingkup')->nullable()->after('bidang_usaha');
                }
                if (! Schema::hasColumn('pkl_dudis', 'pic_jabatan')) {
                    $table->string('pic_jabatan', 150)->nullable()->after('kontak_nama');
                }
                if (! Schema::hasColumn('pkl_dudis', 'tahun_pertama_mou')) {
                    $table->unsignedSmallInteger('tahun_pertama_mou')->nullable()->after('kontak_telepon');
                }
                if (! Schema::hasColumn('pkl_dudis', 'tanggal_mou')) {
                    $table->date('tanggal_mou')->nullable()->after('tahun_pertama_mou');
                }
                if (! Schema::hasColumn('pkl_dudis', 'tahun_habis_mou')) {
                    $table->unsignedSmallInteger('tahun_habis_mou')->nullable()->after('tanggal_mou');
                }
            });
        }

        if (! Schema::hasTable('pkl_dudi_jurusan')) {
            Schema::create('pkl_dudi_jurusan', function (Blueprint $table) {
                $table->id();
                $table->foreignId('pkl_dudi_id')->constrained('pkl_dudis')->cascadeOnDelete();
                $table->foreignId('jurusan_id')->constrained('jurusans')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['pkl_dudi_id', 'jurusan_id'], 'pkl_dudi_jurusan_unique');
            });
        }

        // Backfill otomatis dari kolom bidang_usaha lama secara aman & idempoten
        if (Schema::hasTable('pkl_dudis') && Schema::hasTable('jurusans') && Schema::hasTable('pkl_dudi_jurusan')) {
            $jurusans = DB::table('jurusans')->select(['id', 'kode', 'kode_alias'])->get();
            $dudis = DB::table('pkl_dudis')
                ->whereNotNull('bidang_usaha')
                ->where('bidang_usaha', '!=', '')
                ->select(['id', 'bidang_usaha', 'ruang_lingkup', 'tahun_pertama_mou'])
                ->get();

            $now = now();

            foreach ($dudis as $dudi) {
                $raw = (string) $dudi->bidang_usaha;

                // 1. Kompetensi Keahlian (jurusans)
                foreach ($jurusans as $jur) {
                    $candidates = [strtoupper(trim((string) $jur->kode))];
                    $aliases = is_string($jur->kode_alias) ? json_decode($jur->kode_alias, true) : null;
                    if (is_array($aliases)) {
                        foreach ($aliases as $alias) {
                            $aliasStr = strtoupper(trim((string) $alias));
                            if ($aliasStr !== '') {
                                $candidates[] = $aliasStr;
                            }
                        }
                    }

                    $matched = false;
                    foreach (array_unique(array_filter($candidates)) as $code) {
                        if (preg_match('/\b' . preg_quote($code, '/') . '\b/i', $raw)) {
                            $matched = true;
                            break;
                        }
                    }

                    if ($matched) {
                        DB::table('pkl_dudi_jurusan')->insertOrIgnore([
                            'pkl_dudi_id' => $dudi->id,
                            'jurusan_id' => $jur->id,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }

                $updates = [];

                // 2. Ruang Lingkup (jika belum terisi)
                if ($dudi->ruang_lingkup === null) {
                    $parsedScope = PklDudi::parseRuangLingkupFromText($raw);
                    if (! empty($parsedScope)) {
                        $updates['ruang_lingkup'] = json_encode($parsedScope);
                    }
                }

                // 3. Tahun Pertama Kali MoU (abaikan "Belum MoU" dan typo 3 digit seperti "(202)")
                if ($dudi->tahun_pertama_mou === null) {
                    $parsedYear = PklDudi::parseTahunPertamaMouFromLegacyText($raw);
                    if ($parsedYear !== null) {
                        $updates['tahun_pertama_mou'] = $parsedYear;
                    }
                }

                if (! empty($updates)) {
                    $updates['updated_at'] = $now;
                    DB::table('pkl_dudis')->where('id', $dudi->id)->update($updates);
                }
            }
        }

        Cache::forget('siraga_modules_manifest');
    }

    public function down(): void
    {
        Schema::dropIfExists('pkl_dudi_jurusan');

        if (Schema::hasTable('pkl_dudis')) {
            Schema::table('pkl_dudis', function (Blueprint $table) {
                $cols = array_values(array_filter([
                    'ruang_lingkup',
                    'pic_jabatan',
                    'tahun_pertama_mou',
                    'tanggal_mou',
                    'tahun_habis_mou',
                ], fn (string $c) => Schema::hasColumn('pkl_dudis', $c)));

                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        Cache::forget('siraga_modules_manifest');
    }
};
