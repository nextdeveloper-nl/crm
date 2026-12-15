<?php

namespace NextDeveloper\CRM\Tests\Unit\Filters;

use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\PostgresConnection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\Database\Query\Processors\Processor;
use Illuminate\Http\Request;
use NextDeveloper\CRM\Database\Filters\AccountsPerspectiveQueryFilter;
use PHPUnit\Framework\TestCase;

/**
 * The "is empty" / "is not empty" filters of the customers list (leo4#1526). Only the generated SQL is checked: a
 * plain PHPUnit test with a fake connection, because the Laravel test suite runs against the shared database.
 */
class AccountsPerspectiveEmptyFilterTest extends TestCase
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

    public function test_country_is_empty_matches_accounts_without_a_country(): void
    {
        $builder = $this->filtered(['is_empty' => 'country']);

        $this->assertSame(
            'select * from "crm_accounts_perspective" where ("common_country_id" is null)',
            $builder->toSql()
        );
    }

    public function test_text_fields_also_count_blank_strings_as_empty(): void
    {
        $builder = $this->filtered(['is_empty' => 'country, phone']);

        $this->assertSame(
            'select * from "crm_accounts_perspective" where ("common_country_id" is null) and ("phone_number" is null or trim(phone_number) = ?)',
            $builder->toSql()
        );
        $this->assertSame([''], $builder->getBindings());
    }

    public function test_is_not_empty_requires_a_value(): void
    {
        $builder = $this->filtered(['is_not_empty' => 'domain,owner_email']);

        $this->assertSame(
            'select * from "crm_accounts_perspective" where "common_domain_id" is not null and "account_owners_email" is not null and trim(account_owners_email) <> ?',
            $builder->toSql()
        );
    }

    public function test_unknown_fields_are_ignored_and_never_reach_the_sql(): void
    {
        $builder = $this->filtered(['is_empty' => 'name; drop table x,country']);

        $this->assertSame(
            'select * from "crm_accounts_perspective" where ("common_country_id" is null)',
            $builder->toSql()
        );
    }

    public function test_snake_case_country_id_alias_reaches_the_country_filter(): void
    {
        $filter = new AccountsPerspectiveQueryFilter(new Request);

        // The generated alias called a method that does not exist (commonCountry) and raised a 500.
        $this->assertTrue(method_exists($filter, 'commonCountryId'));
        $source = file_get_contents((new \ReflectionMethod($filter, 'common_country_id'))->getFileName());
        $this->assertStringContainsString('return $this->commonCountryId($value);', $source);
        $this->assertStringNotContainsString('return $this->commonCountry($value);', $source);
    }

    public function test_industry_matches_any_profile_entry_case_insensitively(): void
    {
        $builder = $this->filtered(['industry' => ' Cloud ']);

        $this->assertSame(
            'select * from "crm_accounts_perspective" where exists (select 1 from json_array_elements_text(case when json_typeof(company_profile->\'industry\') = \'array\' then company_profile->\'industry\' else \'[]\'::json end) as profile_item(value) where profile_item.value ilike ?)',
            $builder->toSql()
        );
        $this->assertSame(['%Cloud%'], $builder->getBindings());
    }

    public function test_sector_focus_binds_the_value_and_escapes_like_wildcards(): void
    {
        $builder = $this->filtered(['sector_focus' => "100%_it' or 1=1"]);

        $this->assertStringContainsString("company_profile->'sector_focus'", $builder->toSql());
        $this->assertStringNotContainsString('1=1', $builder->toSql());
        $this->assertSame(["%100\\%\\_it' or 1=1%"], $builder->getBindings());
    }

    public function test_enriched_false_lists_accounts_without_a_profile(): void
    {
        $this->assertSame(
            'select * from "crm_accounts_perspective" where "company_profile" is null',
            $this->filtered(['enriched' => 'false'])->toSql()
        );
        $this->assertSame(
            'select * from "crm_accounts_perspective" where "company_profile" is not null',
            $this->filtered(['enriched' => 'true'])->toSql()
        );
        $this->assertSame(
            'select * from "crm_accounts_perspective"',
            $this->filtered(['enriched' => 'maybe', 'industry' => '  '])->toSql()
        );
    }

    /**
     * @param  array<string, string>  $query
     */
    private function filtered(array $query): Builder
    {
        $model = new class extends Model
        {
            protected $table = 'crm_accounts_perspective';
        };

        $filter = new AccountsPerspectiveQueryFilter(new Request($query));

        return $filter->apply($model->newQuery());
    }
}
