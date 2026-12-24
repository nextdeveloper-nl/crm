<?php

namespace NextDeveloper\CRM\Database\Filters;

use Illuminate\Database\Eloquent\Builder;
use NextDeveloper\Commons\Database\Filters\AbstractQueryFilter;


/**
 * This class automatically puts where clause on database so that use can filter
 * data returned from the query.
 */
class IndustriesQueryFilter extends AbstractQueryFilter
{

    /**
     * @var Builder
     */
    protected $builder;

    /**
     * Part of the name, ignoring case, accents and the Turkish dotted/dotless i (leo4#1586: the industries picker
     * searches the ~18k names on the server, "gida" must find "GIDA / TARIM" and "Gıda"). Both sides are folded with
     * translate(), which needs no extension. % and _ in the value are literal. Hand-edited: if this method is
     * regenerated it falls back to a plain ilike, which still works without the folding.
     */
    public function name($value)
    {
        $from = 'İIıÇçĞğÖöŞşÜüÂâÎîÛûÉéÈèÊêÁáÀàÄäÓóÒòÚúÙùÑñ';
        $to = 'iiiccggoossuuaaiiuueeeeeeaaaaaaoooouuuunn';

        $folded = mb_strtolower(strtr(trim((string) $value), self::foldMap($from, $to)));
        $pattern = '%'.addcslashes($folded, '%_\\').'%';

        return $this->builder->whereRaw("lower(translate(name, ?, ?)) like ?", [$from, $to, $pattern]);
    }

    /**
     * @return array<string, string>
     */
    private static function foldMap(string $from, string $to): array
    {
        return array_combine(mb_str_split($from), mb_str_split($to));
    }


    public function createdAtStart($date)
    {
        return $this->builder->where('created_at', '>=', $date);
    }

    public function createdAtEnd($date)
    {
        return $this->builder->where('created_at', '<=', $date);
    }

    //  This is an alias function of createdAt
    public function created_at_start($value)
    {
        return $this->createdAtStart($value);
    }

    //  This is an alias function of createdAt
    public function created_at_end($value)
    {
        return $this->createdAtEnd($value);
    }

    public function updatedAtStart($date)
    {
        return $this->builder->where('updated_at', '>=', $date);
    }

    public function updatedAtEnd($date)
    {
        return $this->builder->where('updated_at', '<=', $date);
    }

    //  This is an alias function of updatedAt
    public function updated_at_start($value)
    {
        return $this->updatedAtStart($value);
    }

    //  This is an alias function of updatedAt
    public function updated_at_end($value)
    {
        return $this->updatedAtEnd($value);
    }

    public function deletedAtStart($date)
    {
        return $this->builder->where('deleted_at', '>=', $date);
    }

    public function deletedAtEnd($date)
    {
        return $this->builder->where('deleted_at', '<=', $date);
    }

    //  This is an alias function of deletedAt
    public function deleted_at_start($value)
    {
        return $this->deletedAtStart($value);
    }

    //  This is an alias function of deletedAt
    public function deleted_at_end($value)
    {
        return $this->deletedAtEnd($value);
    }

    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE













































}
