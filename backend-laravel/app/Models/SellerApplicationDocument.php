<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SellerApplicationDocument extends Model
{
    use HasFactory;

    protected $table = 'seller_application_documents';

    protected $guarded = [];

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    public const ALLOWED_DOC_TYPES = [
        'vergi_levhasi' => 'Vergi Levhası',
        'imza_sirkuleri' => 'İmza Sirküleri / Beyannamesi',
        'ticaret_sicil' => 'Ticaret Sicil Gazetesi',
        'faaliyet_belgesi' => 'Oda / Faaliyet Belgesi',
        'kimlik_belgesi' => 'Yetkili Kimlik Fotokopisi',
        'marka_yetki' => 'Marka Tescil / Yetkili Satıcı Belgesi',
        'diger' => 'Diğer Destekleyici Belge',
    ];

    protected $casts = [
        'file_size' => 'integer',
        'reviewed_at' => 'datetime',
    ];

    public function application()
    {
        return $this->belongsTo(SellerApplication::class, 'seller_application_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function docTypeLabel(): string
    {
        return self::ALLOWED_DOC_TYPES[$this->doc_type] ?? $this->doc_type;
    }
}
