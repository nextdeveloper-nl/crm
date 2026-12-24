<?php

namespace NextDeveloper\CRM\Tests\Unit\Filters;

use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\PostgresConnection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\Database\Query\Processors\Processor;
use Illuminate\Http\Request;
use NextDeveloper\CRM\Database\Filters\IndustriesQueryFilter;
use PHPUnit\Framework\TestCase;

/**
 * The industries name search (leo4#1586) folds case, accents and the Turkish i on both sides and treats % and _ as
 * literal. Only the generated SQL and bindings are checked here: a fake connection, no database.
 */
class IndustriesNameFilterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $connection = $this->createMock(PostgresConnection::class);
        $connection->method('getQueryGrammar')->willReturn(new PostgresGrammar);
        $connection->method('getPostProcessor')->willReturn(new Processor);
        $connection->method('query')->willReturnCallback(
            fn () => new QueryBuilder($connection, new PostgresGrammar, new Processor)
        );

        $resolver = $this->createMock(ConnectionResolverInterface::class);
        $resolver->method('connection')->willReturn($connection);

        Model::setConnectionResolver($resolver);
    }

    /**
     * @return array{0: string, 1: list<mixed>}
     */
    private function search(string $value): array
    {
        $filter = new IndustriesQueryFilter(Request::create('/crm/industries', 'GET', ['name' => $value]));
        $model = new class extends Model
        {
            protected $table = 'crm_industries';
        };
        $query = $filter->apply($model->newQuery())->getQuery();

        return [$query->toSql(), $query->getBindings()];
    }

    public function test_the_value_is_folded_like_the_column(): void
    {
        [$sql, $bindings] = $this->search('  GIDA İçecek Café ');

        $this->assertStringContainsString('lower(translate(name, ?, ?)) like ?', $sql);
        $this->assertSame('%gida icecek cafe%', $bindings[2]);
    }

    public function test_dotless_and_dotted_i_both_become_i(): void
    {
        $this->assertSame('%gida%', $this->search('gıda')[1][2]);
        $this->assertSame('%bilisim%', $this->search('BİLİŞİM')[1][2]);
    }

    public function test_like_wildcards_in_the_value_are_literal(): void
    {
        $this->assertSame('%100\%%', $this->search('100%')[1][2]);
        $this->assertSame('%a\_b%', $this->search('a_b')[1][2]);
    }

    public function test_both_translate_lists_have_the_same_length(): void
    {
        [, $bindings] = $this->search('x');

        $this->assertSame(mb_strlen($bindings[0]), mb_strlen($bindings[1]));
    }
}
