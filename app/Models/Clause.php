<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Pgvector\Laravel\HasNeighbors;
use Pgvector\Laravel\Vector;

/**
 * One citable unit of a regulation, e.g. "Reg 41(e)".
 *
 * @property int $id
 * @property string $source
 * @property int $regulation_number
 * @property string $clause_ref
 * @property string|null $part
 * @property string|null $subheading
 * @property string|null $heading
 * @property string $text
 * @property int|null $page
 */
class Clause extends Model
{
    use HasNeighbors;

    public const REGULATIONS_TITLE = 'Civil Aviation (Personnel Licensing) Regulations 2018';

    protected $fillable = [
        'source', 'regulation_number', 'clause_ref', 'part', 'subheading', 'heading', 'text', 'page', 'embedding',
    ];

    protected $hidden = ['embedding', 'search_vector'];

    protected function casts(): array
    {
        return ['embedding' => Vector::class];
    }

    /** Full citation shown in the UI, e.g. "Reg 41(e), Civil Aviation (...) Regulations 2018". */
    protected function citation(): Attribute
    {
        return Attribute::get(fn () => $this->clause_ref.', '.self::REGULATIONS_TITLE);
    }

    public function excerpt(int $length = 300): string
    {
        return mb_strimwidth($this->text, 0, $length, '…');
    }
}
