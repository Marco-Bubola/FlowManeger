<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

/**
 * Arte pronta para o Instagram (imagem sem texto que o robô cria no Canva).
 * Fica ligada ao produto pai e, quando é de uma cor/tamanho, à variação.
 */
class InstagramArte extends Model
{
    use SoftDeletes;

    public const NOVA = 'nova';
    public const APROVADA = 'aprovada';
    public const DESCARTADA = 'descartada';
    public const POSTADA = 'postada';

    public const STATUS = [
        self::NOVA => ['Nova do robô', 'bi-stars', 'sky'],
        self::APROVADA => ['Aprovada', 'bi-check-circle-fill', 'emerald'],
        self::POSTADA => ['Postada', 'bi-instagram', 'rose'],
        self::DESCARTADA => ['Descartada', 'bi-x-circle', 'slate'],
    ];

    public const FORMATOS = [
        'post' => ['Post', 1080, 1350],
        'story' => ['Story', 1080, 1920],
    ];

    public const PAPEIS = [
        'capa' => 'Capa',
        'variacao' => 'Cor / tamanho',
        'medidas' => 'Medidas',
        'detalhe' => 'Detalhe',
        'novidade' => 'Novidade',
        'preco' => 'Preço',
    ];

    protected $table = 'instagram_artes';

    protected $fillable = [
        'user_id', 'product_id', 'variation_id', 'formato', 'papel', 'status', 'origem', 'arquivo', 'sha1',
        'lote', 'estilo', 'aprovada_em', 'postada_em',
    ];

    protected $casts = [
        'aprovada_em' => 'datetime',
        'postada_em' => 'datetime',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class)->withoutGlobalScope('team_visibility');
    }

    public function variation()
    {
        return $this->belongsTo(Product::class, 'variation_id')->withoutGlobalScope('team_visibility');
    }

    public function url(): string
    {
        return Storage::disk('public')->url($this->arquivo);
    }

    public function isStory(): bool
    {
        return $this->formato === 'story';
    }

    public function formatoLabel(): string
    {
        return self::FORMATOS[$this->formato][0] ?? 'Post';
    }

    public function papelLabel(): string
    {
        return self::PAPEIS[$this->papel] ?? 'Arte';
    }

    /** Nome do arquivo ao baixar: CODIGO-cor-post-12.jpg */
    public function nomeDownload(): string
    {
        $p = $this->variation ?? $this->product;
        $base = \Illuminate\Support\Str::slug(trim(($p?->product_code ?: 'arte') . ' ' . ($this->variation?->variation_value ?? '')));

        return ($base ?: 'arte') . '-' . $this->formato . '-' . $this->id . '.jpg';
    }

    public function scopeOfUser($q, int $userId)
    {
        return $q->where('user_id', $userId);
    }

    public function deleteFile(): void
    {
        if ($this->arquivo && ! static::withTrashed()->where('arquivo', $this->arquivo)->whereKeyNot($this->id)->exists()) {
            Storage::disk('public')->delete($this->arquivo);
        }
    }
}
