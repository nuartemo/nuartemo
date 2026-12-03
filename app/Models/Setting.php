<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $primaryKey = 'name';

    protected $keyType = 'string';

    public $incrementing = false;

    /** @var list<string> */
    protected $fillable = ['name', 'value'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['value' => 'array'];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function read(string $name): ?array
    {
        return static::query()->find($name)?->value;
    }

    /**
     * @param  array<string, mixed>  $value
     */
    public static function write(string $name, array $value): void
    {
        static::query()->updateOrCreate(['name' => $name], ['value' => $value]);
    }
}
