<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('medicamentos')) {
            Schema::create('medicamentos', function (Blueprint $table) {
                $table->id();
                $table->string('nombre', 150)->unique();
                $table->string('principio_activo', 150);
                $table->string('enfermedad_objetivo', 100);
                $table->string('dosis_recomendada', 180);
                $table->unsignedSmallInteger('dias_retiro')->default(0);
                $table->string('registro_senasica', 60)->nullable();
                $table->boolean('activo')->default(true);
                $table->timestamps();
            });

            $now = now();
            DB::table('medicamentos')->insert([
                [
                    'nombre' => 'Ácido Oxálico 3.5%',
                    'principio_activo' => 'Ácido oxálico dihidratado',
                    'enfermedad_objetivo' => 'Varroa',
                    'dosis_recomendada' => '5 ml por cuadro cubierto de abejas (goteo)',
                    'dias_retiro' => 0,
                    'registro_senasica' => 'Q-SENASICA-OXA',
                    'activo' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'nombre' => 'Apiguard (Timol)',
                    'principio_activo' => 'Timol 25% gel',
                    'enfermedad_objetivo' => 'Varroa',
                    'dosis_recomendada' => '50 g en bandeja por colmena (repetir a los 14 días)',
                    'dias_retiro' => 15,
                    'registro_senasica' => 'Q-SENASICA-TIM',
                    'activo' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'nombre' => 'Apivar (Amitraz)',
                    'principio_activo' => 'Amitraz 500 mg por tira',
                    'enfermedad_objetivo' => 'Varroa',
                    'dosis_recomendada' => '2 tiras por cámara de cría durante 6 semanas',
                    'dias_retiro' => 42,
                    'registro_senasica' => 'Q-SENASICA-AMI',
                    'activo' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'nombre' => 'Trampa de Aceite Vegetal (PEC)',
                    'principio_activo' => 'Aceite vegetal grado alimenticio',
                    'enfermedad_objetivo' => 'Pequeño Escarabajo (PEC)',
                    'dosis_recomendada' => '1 trampa entre cabezales por colmena',
                    'dias_retiro' => 0,
                    'registro_senasica' => 'Control mecánico',
                    'activo' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'nombre' => 'Fumagilina B',
                    'principio_activo' => 'Fumagilina biciclohexilamonio',
                    'enfermedad_objetivo' => 'Nosemosis',
                    'dosis_recomendada' => '25 mg por litro de jarabe 1:1',
                    'dias_retiro' => 30,
                    'registro_senasica' => 'Q-SENASICA-FUM',
                    'activo' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('medicamentos');
    }
};
