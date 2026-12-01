<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class Destination extends Model
{
    protected $fillable = ['source_key', 'name', 'city', 'address', 'needs_review', 'notes'];

    protected $hidden = ['source_key'];

    protected $appends = ['full_address', 'label'];

    protected function casts(): array
    {
        return ['needs_review' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (Destination $destination): void {
            foreach (['name', 'city', 'address'] as $field) {
                $destination->{$field} = trim($destination->{$field});
            }
        });
    }

    protected function fullAddress(): Attribute
    {
        return Attribute::get(fn () => "{$this->address}, {$this->city}, Italia");
    }

    protected function label(): Attribute
    {
        return Attribute::get(fn () => "{$this->name} - {$this->full_address}");
    }
}
