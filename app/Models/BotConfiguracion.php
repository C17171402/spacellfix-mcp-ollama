<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $nombre_taller
 * @property string $slogan
 * @property string $horario
 * @property string $direccion
 * @property string $ciudad
 * @property string|null $telefono_contacto
 * @property string $correo_taller
 * @property string $politica_garantia
 * @property string $politica_diagnostico
 * @property string|null $politica_respaldo
 * @property string|null $politica_abandono
 * @property int $dias_garantia_default
 * @property int $dias_abandono
 * @property string $mensaje_bienvenida
 * @property string|null $instrucciones_extra
 * @property list<array{pregunta: string, respuesta: string}>|null $preguntas_frecuentes
 * @property bool $usar_menu_switch
 * @property bool $enviar_correo_automatico_orden
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable([
    'nombre_taller',
    'slogan',
    'horario',
    'direccion',
    'ciudad',
    'telefono_contacto',
    'correo_taller',
    'politica_garantia',
    'politica_diagnostico',
    'politica_respaldo',
    'politica_abandono',
    'dias_garantia_default',
    'dias_abandono',
    'mensaje_bienvenida',
    'instrucciones_extra',
    'preguntas_frecuentes',
    'usar_menu_switch',
    'enviar_correo_automatico_orden',
])]
class BotConfiguracion extends Model
{
    /** @var list<string> */
    public const SLOGANS_SUGERIDOS = [
        'Servicio especializado',
        'Reparación profesional de dispositivos móviles',
        'Laboratorio técnico en telefonía',
        'Diagnóstico gratuito · Reparación garantizada',
    ];

    protected $table = 'bot_configuraciones';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'preguntas_frecuentes' => 'array',
            'dias_garantia_default' => 'integer',
            'dias_abandono' => 'integer',
            'usar_menu_switch' => 'boolean',
            'enviar_correo_automatico_orden' => 'boolean',
        ];
    }

    public static function actual(): self
    {
        $existente = self::query()->first();
        if ($existente !== null) {
            return $existente;
        }

        return self::query()->create([
            'nombre_taller' => 'SpacellFix',
            'slogan' => 'Servicio especializado',
            'horario' => 'Lunes a Sábado de 10:00 a.m. a 6:00 p.m.',
            'direccion' => 'Culiacán, Sinaloa',
            'ciudad' => 'Culiacán, Sinaloa',
            'telefono_contacto' => '667 995 6403',
            'correo_taller' => 'Spacellfix@gmail.com',
            'politica_garantia' => 'Garantía de 30 días naturales sobre la reparación efectuada únicamente en equipos que no presenten golpes, quebraduras, líneas en pantalla, aplastamiento, humedad ni hayan sido abiertos previamente por otros talleres.',
            'politica_diagnostico' => 'El diagnóstico técnico es gratuito. En equipos que ingresan apagados o con pantalla dañada, las funciones restantes quedan sujetas a verificación una vez restablecido el encendido o instalada la pieza. Equipos mojados no cuentan con garantía.',
            'politica_respaldo' => 'No aceptamos realizar respaldos por seguridad de su información.',
            'politica_abandono' => 'Si no pasa por su dispositivo en un plazo de 90 días naturales, SpacellFix no se hace responsable por el dispositivo.',
            'dias_garantia_default' => 30,
            'dias_abandono' => 90,
            'mensaje_bienvenida' => 'Bienvenido a SpacellFix en Culiacán. Revisión y diagnóstico sin costo.',
            'instrucciones_extra' => 'Indica siempre precios aproximados desglosados en refacción y mano de obra, pregunta si el cliente desea comprobar las calidades disponibles y recuerda nuestro horario de 10:00 a.m. a 6:00 p.m.',
            'preguntas_frecuentes' => [
                [
                    'pregunta' => '¿Tiene costo la revisión o diagnóstico?',
                    'respuesta' => 'No, en SpacellFix el diagnóstico es completamente gratuito.',
                ],
                [
                    'pregunta' => '¿Qué garantía tienen las reparaciones?',
                    'respuesta' => '30 días naturales sobre la reparación realizada, siempre que el equipo no tenga golpes, quebraduras, líneas en pantalla, humedad o intervención de otros talleres. Equipos mojados no llevan garantía.',
                ],
            ],
            'usar_menu_switch' => true,
            'enviar_correo_automatico_orden' => true,
        ]);
    }
}
