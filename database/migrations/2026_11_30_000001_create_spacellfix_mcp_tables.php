<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clientes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('nombre', 120);
            $table->string('apellidos', 120)->default('');
            $table->string('telefono', 30)->unique();
            $table->string('correo')->nullable();
            $table->text('notas')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('modelos_dispositivos', function (Blueprint $table): void {
            $table->id();
            $table->string('tipo', 30)->default('CELULAR');
            $table->string('marca', 60);
            $table->string('modelo', 100);
            $table->string('codigo_modelo', 60)->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->unique(['marca', 'modelo']);
        });

        Schema::create('servicios', function (Blueprint $table): void {
            $table->id();
            $table->string('clave', 80)->unique();
            $table->string('nombre', 140);
            $table->text('descripcion')->nullable();
            $table->boolean('requiere_diagnostico_fisico')->default(false);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('catalogo_precios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('modelo_dispositivo_id')->constrained('modelos_dispositivos')->cascadeOnDelete();
            $table->foreignId('servicio_id')->constrained('servicios')->cascadeOnDelete();
            $table->string('calidad', 40)->default('OEM');
            $table->string('proveedor', 100)->nullable();
            $table->string('estado_precio', 30)->default('CONFIRMADO');
            $table->string('fuente_referencia', 120)->default('Confirmado');
            $table->decimal('costo_pieza', 10, 2)->default(0);
            $table->decimal('mano_obra', 10, 2)->default(0);
            $table->boolean('mano_obra_definida')->default(true);
            $table->decimal('precio_cliente', 10, 2);
            $table->unsignedSmallInteger('tiempo_estimado_horas')->default(2);
            $table->unsignedSmallInteger('garantia_dias')->default(30);
            $table->boolean('activo')->default(true);
            $table->timestamp('confirmado_en')->nullable();
            $table->timestamps();
            $table->unique(['modelo_dispositivo_id', 'servicio_id', 'calidad'], 'catalogo_precio_unico');
        });

        Schema::create('cotizaciones', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('folio', 40)->unique();
            $table->string('public_token', 60)->nullable()->unique();
            $table->foreignUuid('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->foreignId('modelo_dispositivo_id')->constrained('modelos_dispositivos');
            $table->unsignedBigInteger('creado_por_user_id')->nullable();
            $table->string('origen', 20)->default('MCP');
            $table->string('estado', 20)->default('EMITIDA');
            $table->decimal('total_estimado', 10, 2);
            $table->date('vigente_hasta');
            $table->text('notas')->nullable();
            $table->timestamps();
        });

        Schema::create('cotizacion_detalles', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('cotizacion_id')->constrained('cotizaciones')->cascadeOnDelete();
            $table->foreignId('catalogo_precio_id')->nullable()->constrained('catalogo_precios')->nullOnDelete();
            $table->string('servicio_nombre_snapshot', 140);
            $table->string('calidad_snapshot', 40);
            $table->unsignedSmallInteger('cantidad')->default(1);
            $table->decimal('costo_interno_snapshot', 10, 2)->default(0);
            $table->decimal('precio_unitario_snapshot', 10, 2);
            $table->decimal('subtotal_snapshot', 10, 2);
            $table->unsignedSmallInteger('garantia_dias_snapshot')->default(30);
            $table->timestamps();
        });

        Schema::create('ordenes_servicio', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('folio', 40)->unique();
            $table->foreignUuid('cliente_id')->constrained('clientes');
            $table->foreignId('modelo_dispositivo_id')->constrained('modelos_dispositivos');
            $table->foreignUuid('cotizacion_id')->nullable()->constrained('cotizaciones')->nullOnDelete();
            $table->string('origen', 20)->default('WEB');
            $table->string('tipo_servicio', 30)->default('REPARACION');
            $table->string('estado', 30)->default('RECIBIDA');
            $table->boolean('es_garantia')->default(false);
            $table->boolean('esperando_pieza')->default(false);
            $table->text('falla_reportada');
            $table->text('diagnostico')->nullable();
            $table->string('public_token', 60)->nullable()->unique();
            $table->decimal('total_acordado', 10, 2)->default(0);
            $table->decimal('anticipo', 10, 2)->default(0);
            $table->timestamp('fecha_estimada_entrega')->nullable();
            $table->timestamp('fecha_entrega')->nullable();
            $table->timestamps();
        });

        Schema::create('bot_configuraciones', function (Blueprint $table): void {
            $table->id();
            $table->string('nombre_taller', 100)->default('SpacellFix');
            $table->string('slogan', 120)->default('Servicio especializado');
            $table->string('ciudad', 100)->default('Culiacán, Sinaloa');
            $table->string('direccion')->default('Culiacán, Sinaloa (confirmar dirección exacta en mostrador)');
            $table->string('horario', 120)->default('Lunes a Sábado de 10:00 a 18:00 hrs');
            $table->string('correo_taller')->default('Spacellfix@gmail.com');
            $table->string('telefono_contacto', 30)->nullable();
            $table->text('politica_diagnostico');
            $table->text('politica_garantia');
            $table->text('politica_respaldo')->nullable();
            $table->text('politica_abandono')->nullable();
            $table->unsignedSmallInteger('dias_garantia_default')->default(30);
            $table->unsignedSmallInteger('dias_abandono')->default(90);
            $table->boolean('usar_menu_switch')->default(true);
            $table->boolean('enviar_correo_automatico_orden')->default(false);
            $table->text('mensaje_bienvenida')->nullable();
            $table->text('instrucciones_extra')->nullable();
            $table->json('preguntas_frecuentes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_configuraciones');
        Schema::dropIfExists('ordenes_servicio');
        Schema::dropIfExists('cotizacion_detalles');
        Schema::dropIfExists('cotizaciones');
        Schema::dropIfExists('catalogo_precios');
        Schema::dropIfExists('servicios');
        Schema::dropIfExists('modelos_dispositivos');
        Schema::dropIfExists('clientes');
    }
};
