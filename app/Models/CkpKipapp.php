<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class CkpKipapp extends Model
{
    protected $table = 'ckp_kipapp';

    protected $fillable = [
        'user_id',
        'nama_file',
        'bulan',
        'tahun',
        'keterangan',
    ];

    protected $casts = [
        'tahun' => 'integer',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $ckp): void {
            if (! $ckp->isDirty('nama_file')) {
                return;
            }

            $original = $ckp->getOriginal('nama_file');

            if (is_string($original) && $original !== '' && $original !== $ckp->nama_file && Storage::disk('public')->exists($original)) {
                Storage::disk('public')->delete($original);
            }
        });

        static::deleting(function (self $ckp): void {
            if (is_string($ckp->nama_file) && $ckp->nama_file !== '' && Storage::disk('public')->exists($ckp->nama_file)) {
                Storage::disk('public')->delete($ckp->nama_file);
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
