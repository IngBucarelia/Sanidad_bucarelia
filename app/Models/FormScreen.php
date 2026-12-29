<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FormScreen extends Model
{
    public const TYPE_START = 'start';

    public const TYPE_WORKER_DOCUMENT = 'worker_document';

    public const TYPE_SINGLE_CHOICE = 'single_choice';

    public const TYPE_SINGLE_CHOICE_WITH_NUMBER = 'single_choice_with_number';

    public const TYPE_MULTIPLE_CHOICE = 'multiple_choice';

    public const TYPE_LIST_WITH_QUANTITIES = 'list_with_quantities';

    public const TYPE_NUMBER = 'number';

    public const TYPE_TEXT = 'text';

    public const TYPE_DATE = 'date';

    public const TYPE_PHOTO = 'photo';

    public const TYPE_SAVE = 'save';

    public const TYPE_UNKNOWN = 'unknown';

    public const DISPLAY_TEXT_ONLY = 'text_only';

    public const DISPLAY_TEXT_WITH_ICON = 'text_with_icon';

    public const DISPLAY_ICON_ONLY = 'icon_only';

    /**
     * @var array<string, string>
     */
    public const TYPE_OPTIONS = [
        self::TYPE_START => 'Inicio',
        self::TYPE_WORKER_DOCUMENT => 'Cédula del trabajador',
        self::TYPE_SINGLE_CHOICE => 'Selección única',
        self::TYPE_SINGLE_CHOICE_WITH_NUMBER => 'Selección única con valor',
        self::TYPE_MULTIPLE_CHOICE => 'Selección múltiple',
        self::TYPE_LIST_WITH_QUANTITIES => 'Lista con cantidades',
        self::TYPE_NUMBER => 'Número',
        self::TYPE_TEXT => 'Texto o nota',
        self::TYPE_DATE => 'Fecha',
        self::TYPE_PHOTO => 'Foto',
        self::TYPE_SAVE => 'Guardar',
        self::TYPE_UNKNOWN => 'Control no reconocido',
    ];

    /**
     * @var array<string, string>
     */
    public const TYPE_DESCRIPTIONS = [
        self::TYPE_START => 'Mensaje inicial del formulario.',
        self::TYPE_WORKER_DOCUMENT => 'Identifica al trabajador con la cédula descargada en el celular.',
        self::TYPE_SINGLE_CHOICE => 'La persona elige una sola opción.',
        self::TYPE_SINGLE_CHOICE_WITH_NUMBER => 'La persona elige una sola opción y escribe un valor numérico para ella.',
        self::TYPE_MULTIPLE_CHOICE => 'La persona puede marcar varias opciones.',
        self::TYPE_LIST_WITH_QUANTITIES => 'Varias opciones en una pantalla, cada una con una cantidad entera (mínimo 0).',
        self::TYPE_NUMBER => 'Respuesta numérica con mínimo o máximo opcional.',
        self::TYPE_TEXT => 'Respuesta libre o una nota.',
        self::TYPE_DATE => 'Selección de una fecha.',
        self::TYPE_PHOTO => 'Toma o adjunta fotografías.',
        self::TYPE_SAVE => 'Guarda el registro con GPS y continúa hacia uno de sus destinos.',
        self::TYPE_UNKNOWN => 'Muestra la información original de un control no reconocido.',
    ];

    /**
     * @var array<string, string>
     */
    public const ADDABLE_TYPE_OPTIONS = [
        self::TYPE_SINGLE_CHOICE => 'Selección única',
        self::TYPE_SINGLE_CHOICE_WITH_NUMBER => 'Selección única con valor',
        self::TYPE_MULTIPLE_CHOICE => 'Selección múltiple',
        self::TYPE_LIST_WITH_QUANTITIES => 'Lista con cantidades',
        self::TYPE_NUMBER => 'Número',
        self::TYPE_TEXT => 'Texto o nota',
        self::TYPE_DATE => 'Fecha',
        self::TYPE_PHOTO => 'Foto',
    ];

    /**
     * @var array<string, string>
     */
    public const DISPLAY_OPTIONS = [
        self::DISPLAY_TEXT_ONLY => 'Solo texto',
        self::DISPLAY_TEXT_WITH_ICON => 'Texto con icono',
        self::DISPLAY_ICON_ONLY => 'Solo icono',
    ];

    /**
     * @var array<string, string>
     */
    public const OPTION_ICON_OPTIONS = [
        'leaf' => 'Hoja',
        'bug' => 'Plaga',
        'flask' => 'Laboratorio',
        'users' => 'Personas',
        'map' => 'Territorio',
        'shield' => 'Prevención',
        'heart' => 'Salud',
        'folder' => 'Carpeta',
        'clipboard' => 'Registro',
        'droplet' => 'Agua',
        'sun' => 'Clima',
        'warning' => 'Alerta',
        'check' => 'Confirmado',
        'close' => 'Rechazado',
        'camera' => 'Cámara',
        'calendar' => 'Fecha',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'project_form_id',
        'branch_owner_screen_id',
        'branch_option_id',
        'branch_catalog_item_id',
        'next_screen_id',
        'type',
        'source_guid',
        'source_type',
        'source_metadata',
        'title',
        'help_text',
        'is_required',
        'is_return_point',
        'options_display',
        'catalog_id',
        'min_value',
        'max_value',
        'max_photos',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'is_return_point' => 'boolean',
            'min_value' => 'decimal:4',
            'max_value' => 'decimal:4',
            'max_photos' => 'integer',
            'sort_order' => 'integer',
            'branch_owner_screen_id' => 'integer',
            'branch_option_id' => 'integer',
            'branch_catalog_item_id' => 'integer',
            'next_screen_id' => 'integer',
            'source_metadata' => 'array',
        ];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(ProjectForm::class, 'project_form_id');
    }

    public function options(): HasMany
    {
        return $this->hasMany(FormScreenOption::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function buttons(): HasMany
    {
        return $this->hasMany(FormScreenButton::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function nextScreen(): BelongsTo
    {
        return $this->belongsTo(self::class, 'next_screen_id');
    }

    public function catalog(): BelongsTo
    {
        return $this->belongsTo(Catalog::class);
    }

    public function branchOwner(): BelongsTo
    {
        return $this->belongsTo(self::class, 'branch_owner_screen_id');
    }

    public function branchOption(): BelongsTo
    {
        return $this->belongsTo(FormScreenOption::class, 'branch_option_id');
    }

    public function branchCatalogItem(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class, 'branch_catalog_item_id');
    }

    public function isStart(): bool
    {
        return $this->type === self::TYPE_START;
    }

    public function isWorkerDocument(): bool
    {
        return $this->type === self::TYPE_WORKER_DOCUMENT;
    }

    public function isFixed(): bool
    {
        return $this->isStart() || $this->isWorkerDocument();
    }

    public function isChoice(): bool
    {
        return in_array($this->type, [
            self::TYPE_SINGLE_CHOICE,
            self::TYPE_SINGLE_CHOICE_WITH_NUMBER,
            self::TYPE_MULTIPLE_CHOICE,
            self::TYPE_LIST_WITH_QUANTITIES,
        ], true);
    }

    public function isSave(): bool
    {
        return $this->type === self::TYPE_SAVE;
    }

    public function isSingleChoice(): bool
    {
        return in_array($this->type, [
            self::TYPE_SINGLE_CHOICE,
            self::TYPE_SINGLE_CHOICE_WITH_NUMBER,
        ], true);
    }

    public function isListWithQuantities(): bool
    {
        return $this->type === self::TYPE_LIST_WITH_QUANTITIES;
    }

    public function isReturnPoint(): bool
    {
        return ! $this->isFixed() && (bool) $this->is_return_point;
    }

    public function isInBranch(): bool
    {
        return $this->branch_option_id !== null
            || $this->branch_catalog_item_id !== null
            || $this->branch_owner_screen_id !== null;
    }

    public function flowKey(): string
    {
        if ($this->branch_option_id !== null) {
            return 'option:'.$this->branch_option_id;
        }

        if ($this->branch_catalog_item_id !== null) {
            return 'item:'.((int) $this->branch_owner_screen_id).':'.$this->branch_catalog_item_id;
        }

        if ($this->branch_owner_screen_id !== null) {
            return 'orphan:'.$this->branch_owner_screen_id;
        }

        return 'main';
    }

    public function typeLabel(): string
    {
        return self::TYPE_OPTIONS[$this->type] ?? ucfirst((string) $this->type);
    }
}
