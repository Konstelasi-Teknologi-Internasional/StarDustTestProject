<?php

namespace App\Services\Inventory;

use App\Models\CustomFieldDefinition;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use StarDust\Slot\SlotReserver;
use StarDust\StarDust;

class CustomFieldManager
{
    public function __construct(
        private readonly StarDust $stardust
    ) {}

    /**
     * Ambil definisi custom field yang aktif dan dapat diakses user saat ini.
     *
     * @return Collection<int, CustomFieldDefinition>
     */
    public function getScopedDefinitions(?User $user): Collection
    {
        return CustomFieldDefinition::where(function ($query) use ($user) {
            $query->whereNull('user_id');
            if ($user && $user->id) {
                $query->orWhere('user_id', $user->id);
            }
        })->get();
    }

    /**
     * Ekstraksi dan casting atribut kustom dari Request (baik yang terdefinisi maupun key-val dinamis).
     *
     * @param  Collection<int, CustomFieldDefinition>  $customDefs
     * @return array<string, mixed>
     */
    public function processRequestFields(Request $request, int $barangModelId, Collection $customDefs): array
    {
        $fields = [];

        // 1. Proses defined custom fields
        if ($request->has('custom_defined')) {
            $defined = (array) $request->input('custom_defined');
            foreach ($defined as $keyName => $valStr) {
                if ($valStr !== null && $valStr !== '') {
                    $slug = Str::slug($keyName, '_');
                    $def = $customDefs->first(fn ($d) => $d->name === $slug || Str::slug($d->label, '_') === $slug);
                    $type = $def ? $def->type : 'text';
                    $this->ensureStarDustFieldSlot($slug, $type, $barangModelId);
                    $casted = $this->castValue($valStr, $type);
                    if ($casted !== null) {
                        $fields[$slug] = $casted;
                    }
                }
            }
        }

        // 2. Proses dynamic key-value pairs
        if ($request->has('custom_keys') && $request->has('custom_vals')) {
            $keys = (array) $request->input('custom_keys');
            $vals = (array) $request->input('custom_vals');
            $types = (array) $request->input('custom_types', []);
            foreach ($keys as $idx => $k) {
                $keyName = Str::slug(trim((string) $k), '_');
                $valStr = trim((string) ($vals[$idx] ?? ''));
                $typeStr = strtolower(trim((string) ($types[$idx] ?? 'text')));

                if (! empty($keyName) && $valStr !== '') {
                    $this->ensureStarDustFieldSlot($keyName, $typeStr, $barangModelId);
                    $casted = $this->castValue($valStr, $typeStr);
                    if ($casted !== null) {
                        $fields[$keyName] = $casted;
                    }
                }
            }
        }

        return $fields;
    }

    /**
     * Daftarkan atribut custom ke schema StarDust dan alokasikan slot indeksnya.
     */
    public function ensureStarDustFieldSlot(string $fieldName, string $fieldType, int $barangModelId): void
    {
        $slug = Str::slug($fieldName, '_');
        if (empty($slug)) {
            return;
        }

        $declaredType = match (strtolower(trim($fieldType))) {
            'number', 'numeric', 'float', 'double' => 'numeric',
            'integer', 'int', 'boolean', 'bool' => 'int',
            'date', 'datetime' => 'datetime',
            default => 'string',
        };

        try {
            $fieldId = $this->stardust->schemaBuilder()->defineField(
                modelId: $barangModelId,
                name: $slug,
                declaredType: $declaredType,
                isFilterable: true
            );

            $pdo = $this->stardust->pdo();
            $reserver = new SlotReserver(
                $pdo,
                $this->stardust->config()->clock,
                $this->stardust->logger()
            );
            $reserver->reserve($fieldId);
        } catch (\Throwable $e) {
            // Field sudah terdaftar atau slot sudah dialokasikan
        }
    }

    /**
     * Konversi nilai atribut custom sesuai dengan tipe data yang ditentukan.
     */
    public function castValue(mixed $value, string $type): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        $type = strtolower(trim($type));

        return match ($type) {
            'number', 'numeric', 'integer', 'float' => is_numeric($value)
                ? (str_contains((string) $value, '.') ? (float) $value : (int) $value)
                : (int) $value,
            'date' => date('Y-m-d', strtotime((string) $value)),
            'datetime' => date('Y-m-d H:i:s', strtotime((string) $value)),
            'boolean', 'bool' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            default => (string) $value,
        };
    }
}
