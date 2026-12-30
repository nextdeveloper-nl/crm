<?php

namespace NextDeveloper\CRM\Database\Filters;

use Illuminate\Database\Eloquent\Builder;
use NextDeveloper\Commons\Database\Filters\AbstractQueryFilter;
                        

/**
 * This class automatically puts where clause on database so that use can filter
 * data returned from the query.
 */
class AccountsPerspectiveQueryFilter extends AbstractQueryFilter
{
    /**
     * Filter by tags. Comma-separated tag names match accounts that have
     * all of the given tags. Prefix a tag with "!" to match accounts that
     * do NOT have that tag (e.g. "LeadOcean,!Disabled").
     *
     * @param  $values
     * @return Builder
     */
    public function tags($values)
    {
        $tags = explode(',', $values);

        $includeTags = [];
        $excludeTags = [];

        foreach ($tags as $tag) {
            $tag = trim($tag);

            if ($tag === '') {
                continue;
            }

            if (str_starts_with($tag, '!')) {
                $excludeTags[] = substr($tag, 1);
            } else {
                $includeTags[] = $tag;
            }
        }

        if ($includeTags) {
            $placeholders = implode(',', array_fill(0, count($includeTags), '?'));
            $this->builder->whereRaw("tags @> ARRAY[{$placeholders}]::text[]", $includeTags);
        }

        if ($excludeTags) {
            $placeholders = implode(',', array_fill(0, count($excludeTags), '?'));
            $this->builder->whereRaw("NOT (tags && ARRAY[{$placeholders}]::text[])", $excludeTags);
        }

        return $this->builder;
    }

    /**
     * @var Builder
     */
    protected $builder;

    public function name($value)
    {
        return $this->builder->where('name', 'ilike', '%' . $value . '%');
    }


    public function accountOwnersFullname($value)
    {
        return $this->builder->where('account_owners_fullname', 'ilike', '%' . $value . '%');
    }

        //  This is an alias function of accountOwnersFullname
    public function account_owners_fullname($value)
    {
        return $this->accountOwnersFullname($value);
    }

    public function accountOwnersEmail($value)
    {
        return $this->builder->where('account_owners_email', 'ilike', '%' . $value . '%');
    }

        //  This is an alias function of accountOwnersEmail
    public function account_owners_email($value)
    {
        return $this->accountOwnersEmail($value);
    }

    public function accountOwnersPhoneNumber($value)
    {
        return $this->builder->where('account_owners_phone_number', 'ilike', '%' . $value . '%');
    }

        //  This is an alias function of accountOwnersPhoneNumber
    public function account_owners_phone_number($value)
    {
        return $this->accountOwnersPhoneNumber($value);
    }

    public function domainName($value)
    {
        return $this->builder->where('domain_name', 'ilike', '%' . $value . '%');
    }

        //  This is an alias function of domainName
    public function domain_name($value)
    {
        return $this->domainName($value);
    }

    public function countryName($value)
    {
        return $this->builder->where('country_name', 'ilike', '%' . $value . '%');
    }

        //  This is an alias function of countryName
    public function country_name($value)
    {
        return $this->countryName($value);
    }

    public function phoneNumber($value)
    {
        return $this->builder->where('phone_number', 'ilike', '%' . $value . '%');
    }

        //  This is an alias function of phoneNumber
    public function phone_number($value)
    {
        return $this->phoneNumber($value);
    }

    public function description($value)
    {
        return $this->builder->where('description', 'ilike', '%' . $value . '%');
    }


    public function accountType($value)
    {
        return $this->builder->where('account_type', 'ilike', '%' . $value . '%');
    }

        //  This is an alias function of accountType
    public function account_type($value)
    {
        return $this->accountType($value);
    }

    public function position($value)
    {
        return $this->builder->where('position', 'ilike', '%' . $value . '%');
    }


    public function disqualificationReason($value)
    {
        return $this->builder->where('disqualification_reason', 'ilike', '%' . $value . '%');
    }

        //  This is an alias function of disqualificationReason
    public function disqualification_reason($value)
    {
        return $this->disqualificationReason($value);
    }

    public function officePhoneNumber($value)
    {
        return $this->builder->where('office_phone_number', 'ilike', '%' . $value . '%');
    }

        //  This is an alias function of officePhoneNumber
    public function office_phone_number($value)
    {
        return $this->officePhoneNumber($value);
    }

    public function officePhoneExtension($value)
    {
        return $this->builder->where('office_phone_extension', 'ilike', '%' . $value . '%');
    }

        //  This is an alias function of officePhoneExtension
    public function office_phone_extension($value)
    {
        return $this->officePhoneExtension($value);
    }

    public function officeEmail($value)
    {
        return $this->builder->where('office_email', 'ilike', '%' . $value . '%');
    }

        //  This is an alias function of officeEmail
    public function office_email($value)
    {
        return $this->officeEmail($value);
    }

    public function disablingReason($value)
    {
        return $this->builder->where('disabling_reason', 'ilike', '%' . $value . '%');
    }

        //  This is an alias function of disablingReason
    public function disabling_reason($value)
    {
        return $this->disablingReason($value);
    }

    public function suspensionReason($value)
    {
        return $this->builder->where('suspension_reason', 'ilike', '%' . $value . '%');
    }

        //  This is an alias function of suspensionReason
    public function suspension_reason($value)
    {
        return $this->suspensionReason($value);
    }

    public function riskLevel($value)
    {
        $operator = substr($value, 0, 1);

        if ($operator != '<' || $operator != '>') {
            $operator = '=';
        } else {
            $value = substr($value, 1);
        }

        return $this->builder->where('risk_level', $operator, $value);
    }

        //  This is an alias function of riskLevel
    public function risk_level($value)
    {
        return $this->riskLevel($value);
    }

    public function totalUserCount($value)
    {
        $operator = substr($value, 0, 1);

        if ($operator != '<' || $operator != '>') {
            $operator = '=';
        } else {
            $value = substr($value, 1);
        }

        return $this->builder->where('total_user_count', $operator, $value);
    }

        //  This is an alias function of totalUserCount
    public function total_user_count($value)
    {
        return $this->totalUserCount($value);
    }

    public function registeredUserCount($value)
    {
        $operator = substr($value, 0, 1);

        if ($operator != '<' || $operator != '>') {
            $operator = '=';
        } else {
            $value = substr($value, 1);
        }

        return $this->builder->where('registered_user_count', $operator, $value);
    }

        //  This is an alias function of registeredUserCount
    public function registered_user_count($value)
    {
        return $this->registeredUserCount($value);
    }

    public function isPayingCustomer($value)
    {
        return $this->builder->where('is_paying_customer', $value);
    }

        //  This is an alias function of isPayingCustomer
    public function is_paying_customer($value)
    {
        return $this->isPayingCustomer($value);
    }

    public function isSdrQualified($value)
    {
        return $this->builder->where('is_sdr_qualified', $value);
    }

        //  This is an alias function of isSdrQualified
    public function is_sdr_qualified($value)
    {
        return $this->isSdrQualified($value);
    }

    public function isSdrQualificationRequired($value)
    {
        return $this->builder->where('is_sdr_qualification_required', $value);
    }

        //  This is an alias function of isSdrQualificationRequired
    public function is_sdr_qualification_required($value)
    {
        return $this->isSdrQualificationRequired($value);
    }

    public function isDisabled($value)
    {
        return $this->builder->where('is_disabled', $value);
    }

        //  This is an alias function of isDisabled
    public function is_disabled($value)
    {
        return $this->isDisabled($value);
    }

    public function isSuspended($value)
    {
        return $this->builder->where('is_suspended', $value);
    }

        //  This is an alias function of isSuspended
    public function is_suspended($value)
    {
        return $this->isSuspended($value);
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

    public function commonDomainId($value)
    {
            $commonDomain = \NextDeveloper\Commons\Database\Models\Domains::where('uuid', $value)->first();

        if($commonDomain) {
            return $this->builder->where('common_domain_id', '=', $commonDomain->id);
        }
    }

        //  This is an alias function of commonDomain
    public function common_domain_id($value)
    {
        return $this->commonDomainId($value);
    }

    public function commonCountryId($value)
    {
            $commonCountry = \NextDeveloper\Commons\Database\Models\Countries::where('uuid', $value)->first();

        if($commonCountry) {
            return $this->builder->where('common_country_id', '=', $commonCountry->id);
        }
    }

        //  This is an alias function of commonCountry
    public function common_country_id($value)
    {
        return $this->commonCountryId($value);
    }

    public function iamAccountTypeId($value)
    {
            $iamAccountType = \NextDeveloper\IAM\Database\Models\AccountTypes::where('uuid', $value)->first();

        if($iamAccountType) {
            return $this->builder->where('iam_account_type_id', '=', $iamAccountType->id);
        }
    }

        //  This is an alias function of iamAccountType
    public function iam_account_type_id($value)
    {
        return $this->iamAccountTypeId($value);
    }

    public function commonCityId($value)
    {
            $commonCity = \NextDeveloper\Commons\Database\Models\Cities::where('uuid', $value)->first();

        if($commonCity) {
            return $this->builder->where('common_city_id', '=', $commonCity->id);
        }
    }

        //  This is an alias function of commonCity
    public function common_city_id($value)
    {
        return $this->commonCityId($value);
    }

    public function iamUserId($value)
    {
            $iamUser = \NextDeveloper\IAM\Database\Models\Users::where('uuid', $value)->first();

        if($iamUser) {
            return $this->builder->where('iam_user_id', '=', $iamUser->id);
        }
    }


    public function iamAccountId($value)
    {
            $iamAccount = \NextDeveloper\IAM\Database\Models\Accounts::where('uuid', $value)->first();

        if($iamAccount) {
            return $this->builder->where('iam_account_id', '=', $iamAccount->id);
        }
    }


    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

    /**
     * Fields the "is empty" / "is not empty" filters accept, keyed by the name the API takes. A field is empty when
     * its column is NULL or, for text columns, an empty or whitespace-only string.
     *
     * @var array<string, array{column: string, text: bool}>
     */
    public const EMPTY_FILTER_FIELDS = [
        'country' => ['column' => 'common_country_id', 'text' => false],
        'city' => ['column' => 'common_city_id', 'text' => false],
        'domain' => ['column' => 'common_domain_id', 'text' => false],
        'phone' => ['column' => 'phone_number', 'text' => true],
        'description' => ['column' => 'description', 'text' => true],
        'owner' => ['column' => 'iam_user_id', 'text' => false],
        'owner_name' => ['column' => 'account_owners_fullname', 'text' => true],
        'owner_email' => ['column' => 'account_owners_email', 'text' => true],
        'owner_phone' => ['column' => 'account_owners_phone_number', 'text' => true],
        'office_email' => ['column' => 'office_email', 'text' => true],
        'office_phone' => ['column' => 'office_phone_number', 'text' => true],
    ];

    /**
     * Accounts where every listed field is empty, e.g. is_empty=country or is_empty=country,phone (leo4#1526).
     * Unknown field names are ignored.
     *
     * @param  string|array<int, string>  $value
     */
    public function isEmpty($value): Builder
    {
        foreach (self::emptyFilterFields($value) as $field) {
            $this->builder->where(function ($query) use ($field) {
                $query->whereNull($field['column']);

                if ($field['text']) {
                    $query->orWhereRaw('trim('.$field['column'].') = ?', ['']);
                }
            });
        }

        return $this->builder;
    }

    //  This is an alias function of isEmpty
    public function is_empty($value): Builder
    {
        return $this->isEmpty($value);
    }

    /**
     * Accounts where every listed field has a value, e.g. is_not_empty=domain. Unknown field names are ignored.
     *
     * @param  string|array<int, string>  $value
     */
    public function isNotEmpty($value): Builder
    {
        foreach (self::emptyFilterFields($value) as $field) {
            $this->builder->whereNotNull($field['column']);

            if ($field['text']) {
                $this->builder->whereRaw('trim('.$field['column'].') <> ?', ['']);
            }
        }

        return $this->builder;
    }

    //  This is an alias function of isNotEmpty
    public function is_not_empty($value): Builder
    {
        return $this->isNotEmpty($value);
    }

    /**
     * Accounts whose enriched profile lists an industry containing the value, case-insensitively (leo4#1470), e.g.
     * industry=cloud matches "Cloud Computing".
     */
    public function industry($value): Builder
    {
        return $this->profileListContains('industry', $value);
    }

    /**
     * Accounts whose enriched profile lists a sector focus containing the value, case-insensitively (leo4#1470).
     */
    public function sectorFocus($value): Builder
    {
        return $this->profileListContains('sector_focus', $value);
    }

    //  This is an alias function of sectorFocus
    public function sector_focus($value): Builder
    {
        return $this->sectorFocus($value);
    }

    /**
     * enriched=false: accounts never enriched (no company_profile). enriched=true: accounts with a profile.
     */
    public function enriched($value): Builder
    {
        $enriched = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        if ($enriched === null) {
            return $this->builder;
        }

        return $enriched
            ? $this->builder->whereNotNull('company_profile')
            : $this->builder->whereNull('company_profile');
    }

    /**
     * @param  string  $field  one of CompanyProfileHelper::LIST_FIELDS, never request input
     */
    private function profileListContains(string $field, $value): Builder
    {
        $value = is_string($value) ? trim($value) : '';

        if ($value === '') {
            return $this->builder;
        }

        // The key is a constant from this class, the search text is bound. A profile whose key is not an array (never
        // written by CompanyProfileHelper, but possible in old rows) is read as an empty list instead of raising.
        $list = "case when json_typeof(company_profile->'".$field."') = 'array' then company_profile->'".$field."' else '[]'::json end";

        return $this->builder->whereRaw(
            'exists (select 1 from json_array_elements_text('.$list.') as profile_item(value) where profile_item.value ilike ?)',
            ['%'.addcslashes($value, '%_\\').'%']
        );
    }

    /**
     * @param  string|array<int, string>  $value
     * @return array<int, array{column: string, text: bool}>
     */
    private static function emptyFilterFields($value): array
    {
        $names = is_array($value) ? $value : explode(',', (string) $value);
        $fields = [];

        foreach ($names as $name) {
            $name = strtolower(trim((string) $name));

            if (isset(self::EMPTY_FILTER_FIELDS[$name])) {
                $fields[$name] = self::EMPTY_FILTER_FIELDS[$name];
            }
        }

        return array_values($fields);
    }

    /**
     * Exact match on many domains in one request: domainNames=acme.com,globex.com
     * (or domainNames[]=...). Lets the panel check a whole contact list at once instead
     * of one request per domain. Case and a leading "www." are ignored.
     */
    public function domainNames($value)
    {
        $domains = [];

        foreach (is_array($value) ? $value : explode(',', (string) $value) as $domain) {
            $domain = preg_replace('/^www\./', '', strtolower(trim($domain)));

            if ($domain !== '') {
                $domains[] = $domain;
                $domains[] = 'www.' . $domain;
            }
        }

        if (!$domains) {
            return $this->builder->whereRaw('false');
        }

        return $this->builder->whereIn(\Illuminate\Support\Facades\DB::raw('lower(domain_name)'), $domains);
    }
}
