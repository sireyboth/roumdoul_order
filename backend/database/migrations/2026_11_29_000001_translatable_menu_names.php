<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menu names in any language: name_km / name_en / name_zh (and description_*) become one JSON
 * column per field, {"km": "...", "en": "...", "zh": "..."}. Each restaurant picks its languages
 * (companies.languages, first = main language). Order items keep their km/en columns (staff
 * screens, reports) and also copy every language in `names`, so a guest's order shows in
 * the language they read the menu in.
 */
return new class extends Migration
{
    /** table => [new column => [language => old column]] */
    private const COLUMNS = [
        'categories' => ['name' => ['km' => 'name_km', 'en' => 'name_en', 'zh' => 'name_zh']],
        'menu_items' => [
            'name' => ['km' => 'name_km', 'en' => 'name_en', 'zh' => 'name_zh'],
            'description' => ['km' => 'description_km', 'en' => 'description_en'],
        ],
        'option_groups' => ['name' => ['km' => 'name_km', 'en' => 'name_en']],
        'options' => ['name' => ['km' => 'name_km', 'en' => 'name_en']],
    ];

    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            // ["km", "en"] when empty. First = main language (required on every menu name).
            $table->json('languages')->nullable()->after('currency');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->json('names')->nullable()->after('name_en');
        });

        foreach (self::COLUMNS as $tableName => $fields) {
            Schema::table($tableName, function (Blueprint $table) use ($fields) {
                foreach (array_keys($fields) as $column) {
                    $table->json($column)->nullable()->after('id');
                }
            });

            $this->copy($tableName, $fields, toJson: true);

            Schema::table($tableName, function (Blueprint $table) use ($fields) {
                $table->dropColumn(array_merge(...array_values(array_map('array_values', $fields))));
            });
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $tableName => $fields) {
            Schema::table($tableName, function (Blueprint $table) use ($fields) {
                foreach ($fields as $languages) {
                    foreach ($languages as $code => $old) {
                        $required = str_starts_with($old, 'name_') && $code !== 'zh';
                        $type = str_starts_with($old, 'description_') ? 'text' : 'string';
                        $col = $table->{$type}($old);
                        $required ? $col->default('') : $col->nullable();
                    }
                }
            });

            $this->copy($tableName, $fields, toJson: false);

            Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn(array_keys($fields)));
        }

        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('names'));
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('languages'));
    }

    /** @param  array<string, array<string, string>>  $fields */
    private function copy(string $tableName, array $fields, bool $toJson): void
    {
        DB::table($tableName)->orderBy('id')->chunkById(500, function ($rows) use ($tableName, $fields, $toJson) {
            foreach ($rows as $row) {
                $update = [];
                foreach ($fields as $column => $languages) {
                    if ($toJson) {
                        $values = [];
                        foreach ($languages as $code => $old) {
                            $value = trim((string) ($row->{$old} ?? ''));
                            if ($value !== '') {
                                $values[$code] = $value;
                            }
                        }
                        $update[$column] = $values ? json_encode($values, JSON_UNESCAPED_UNICODE) : null;
                    } else {
                        $values = json_decode((string) ($row->{$column} ?? ''), true) ?: [];
                        foreach ($languages as $code => $old) {
                            $update[$old] = $values[$code] ?? ($code === 'zh' || str_starts_with($old, 'description_') ? null : ($values['en'] ?? $values['km'] ?? ''));
                        }
                    }
                }
                DB::table($tableName)->where('id', $row->id)->update($update);
            }
        });
    }
};
