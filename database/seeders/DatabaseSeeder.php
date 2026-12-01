<?php

namespace Database\Seeders;

use App\Models\BotConfiguracion;
use App\Models\CatalogoPrecio;
use App\Models\Cliente;
use App\Models\ModeloDispositivo;
use App\Models\OrdenServicio;
use App\Models\Servicio;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        BotConfiguracion::actual();

        $servicios = [
            'cambio-pantalla' => Servicio::query()->updateOrCreate(
                ['clave' => 'cambio-pantalla'],
                ['nombre' => 'Cambio de pantalla', 'descripcion' => 'Reemplazo de módulo display/táctil.', 'activo' => true],
            ),
            'cambio-bateria' => Servicio::query()->updateOrCreate(
                ['clave' => 'cambio-bateria'],
                ['nombre' => 'Cambio de batería', 'descripcion' => 'Instalación de batería nueva con calibración.', 'activo' => true],
            ),
            'centro-carga' => Servicio::query()->updateOrCreate(
                ['clave' => 'centro-carga'],
                ['nombre' => 'Cambio de placa / flex de carga (subplaca completa)', 'descripcion' => 'Reemplazo completo de subplaca o flex de carga.', 'activo' => true],
            ),
            'cambio-pin-carga' => Servicio::query()->updateOrCreate(
                ['clave' => 'cambio-pin-carga'],
                ['nombre' => 'Cambio de pin de carga (microsoldadura)', 'descripcion' => 'Reemplazo únicamente del conector de carga mediante microsoldadura.', 'activo' => true],
            ),
            'tapa-trasera' => Servicio::query()->updateOrCreate(
                ['clave' => 'tapa-trasera'],
                ['nombre' => 'Cambio de tapa / cristal trasero', 'descripcion' => 'Sustitución de tapa trasera o cristal.', 'activo' => true],
            ),
        ];

        $modelos = [
            'iphone-12' => ModeloDispositivo::query()->updateOrCreate(
                ['marca' => 'Apple', 'modelo' => 'iPhone 12'],
                ['tipo' => 'CELULAR', 'codigo_modelo' => 'A2403', 'activo' => true],
            ),
            'iphone-13' => ModeloDispositivo::query()->updateOrCreate(
                ['marca' => 'Apple', 'modelo' => 'iPhone 13'],
                ['tipo' => 'CELULAR', 'codigo_modelo' => 'A2633', 'activo' => true],
            ),
            'galaxy-a54' => ModeloDispositivo::query()->updateOrCreate(
                ['marca' => 'Samsung', 'modelo' => 'Galaxy A54 5G'],
                ['tipo' => 'CELULAR', 'codigo_modelo' => 'SM-A546E', 'activo' => true],
            ),
            'redmi-note-13' => ModeloDispositivo::query()->updateOrCreate(
                ['marca' => 'Xiaomi', 'modelo' => 'Redmi Note 13'],
                ['tipo' => 'CELULAR', 'codigo_modelo' => '23129RAA4G', 'activo' => true],
            ),
        ];

        $tarifas = [
            // Apple iPhone 12 (flujo principal de la demostración)
            ['iphone-12', 'cambio-pantalla', 'INCELL', 380, 570, 950, 2, 30],
            ['iphone-12', 'cambio-pantalla', 'OLED', 760, 750, 1510, 2, 30],
            ['iphone-12', 'cambio-pantalla', 'ORIGINAL', 1200, 900, 2100, 2, 30],
            ['iphone-12', 'cambio-pin-carga', 'MICROSOLDADURA', 60, 435, 495, 2, 30],
            ['iphone-12', 'centro-carga', 'OEM', 180, 420, 600, 1, 30],
            ['iphone-12', 'cambio-bateria', 'OEM', 260, 490, 750, 1, 30],
            ['iphone-12', 'tapa-trasera', 'OEM', 140, 360, 500, 2, 30],

            // Apple iPhone 13
            ['iphone-13', 'cambio-pantalla', 'INCELL', 450, 650, 1100, 2, 30],
            ['iphone-13', 'cambio-pantalla', 'OLED', 950, 740, 1690, 2, 30],
            ['iphone-13', 'cambio-pantalla', 'ORIGINAL', 1450, 1050, 2500, 2, 30],
            ['iphone-13', 'cambio-pin-carga', 'MICROSOLDADURA', 70, 480, 550, 2, 30],
            ['iphone-13', 'centro-carga', 'OEM', 220, 450, 670, 1, 30],

            // Samsung Galaxy A54 5G
            ['galaxy-a54', 'cambio-pantalla', 'INCELL', 360, 540, 900, 2, 30],
            ['galaxy-a54', 'cambio-pantalla', 'OLED', 850, 650, 1500, 2, 30],
            ['galaxy-a54', 'cambio-pin-carga', 'MICROSOLDADURA', 45, 355, 400, 2, 30],
            ['galaxy-a54', 'centro-carga', 'OEM', 130, 320, 450, 1, 30],

            // Xiaomi Redmi Note 13
            ['redmi-note-13', 'cambio-pantalla', 'INCELL', 300, 450, 750, 2, 30],
            ['redmi-note-13', 'cambio-pantalla', 'OLED', 680, 570, 1250, 2, 30],
            ['redmi-note-13', 'centro-carga', 'OEM', 110, 290, 400, 1, 30],
        ];

        foreach ($tarifas as [$modKey, $srvKey, $calidad, $costo, $mo, $precioCliente, $horas, $garantia]) {
            CatalogoPrecio::query()->updateOrCreate(
                [
                    'modelo_dispositivo_id' => $modelos[$modKey]->id,
                    'servicio_id' => $servicios[$srvKey]->id,
                    'calidad' => $calidad,
                ],
                [
                    'estado_precio' => CatalogoPrecio::ESTADO_CONFIRMADO,
                    'fuente_referencia' => 'Confirmado',
                    'costo_pieza' => number_format($costo, 2, '.', ''),
                    'mano_obra' => number_format($mo, 2, '.', ''),
                    'mano_obra_definida' => true,
                    'precio_cliente' => number_format($precioCliente, 2, '.', ''),
                    'tiempo_estimado_horas' => $horas,
                    'garantia_dias' => $garantia,
                    'activo' => true,
                    'confirmado_en' => now(),
                ],
            );
        }

        $clienteDemo = Cliente::query()->updateOrCreate(
            ['telefono' => '6671234567'],
            [
                'nombre' => 'Carlos',
                'apellidos' => 'Mendoza',
                'correo' => 'carlos.demo@example.com',
                'activo' => true,
            ],
        );

        OrdenServicio::query()->updateOrCreate(
            ['folio' => 'SF-2UD5'],
            [
                'cliente_id' => $clienteDemo->id,
                'modelo_dispositivo_id' => $modelos['iphone-12']->id,
                'origen' => 'WEB',
                'tipo_servicio' => OrdenServicio::TIPO_REPARACION,
                'estado' => OrdenServicio::ESTADO_EN_REPARACION,
                'falla_reportada' => 'Cambio de placa / flex de carga (subplaca completa)',
                'diagnostico' => 'Subplaca de carga con pines sulfatados; se reemplaza módulo completo.',
                'total_acordado' => '600.00',
                'anticipo' => '200.00',
                'fecha_estimada_entrega' => now()->addHours(2),
            ],
        );

        OrdenServicio::query()->updateOrCreate(
            ['folio' => 'SF-7K2M'],
            [
                'cliente_id' => $clienteDemo->id,
                'modelo_dispositivo_id' => $modelos['iphone-12']->id,
                'origen' => 'WEB',
                'tipo_servicio' => OrdenServicio::TIPO_REPARACION,
                'estado' => OrdenServicio::ESTADO_LISTA_PARA_ENTREGA,
                'falla_reportada' => 'Cambio de pantalla (OLED)',
                'diagnostico' => 'Pantalla OLED instalada y probada correctamente.',
                'total_acordado' => '1510.00',
                'anticipo' => '500.00',
            ],
        );
    }
}
