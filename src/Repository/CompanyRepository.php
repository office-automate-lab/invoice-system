<?php

declare(strict_types=1);

namespace App\Repository;

final class CompanyRepository extends Repository
{
    public const FIELDS = [
        'company_name', 'trade_name', 'representative', 'postal_code', 'address1', 'address2', 'tel', 'fax',
        'email', 'website', 'registration_number', 'show_registration_number', 'show_tax_breakdown',
        'show_reduced_rate_mark', 'bank_name', 'bank_branch', 'bank_account_type', 'bank_account_number',
        'bank_account_holder', 'rounding_mode', 'price_mode', 'payment_terms_days', 'quote_valid_days', 'default_note',
    ];

    /** @return array<string,mixed> 未登録なら初期値 */
    public function get(int $orgId): array
    {
        $row = $this->one('SELECT * FROM company_profiles WHERE organization_id = :org', ['org' => $orgId]);
        if ($row !== null) {
            return $row;
        }
        $this->run('INSERT IGNORE INTO company_profiles (organization_id) VALUES (:org)', ['org' => $orgId]);
        return $this->one('SELECT * FROM company_profiles WHERE organization_id = :org', ['org' => $orgId]) ?? [];
    }

    /** @param array<string,mixed> $data */
    public function update(int $orgId, array $data): void
    {
        $this->get($orgId);
        $sets = [];
        $params = ['org' => $orgId];
        foreach (self::FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                $sets[] = "{$field} = :{$field}";
                $params[$field] = $data[$field];
            }
        }
        if ($sets) {
            $this->run('UPDATE company_profiles SET ' . implode(', ', $sets) . ' WHERE organization_id = :org', $params);
        }
    }

    /** @param 'logo'|'seal' $kind */
    public function setImage(int $orgId, string $kind, ?string $path): void
    {
        $column = $kind === 'logo' ? 'logo_path' : 'seal_path';
        $this->get($orgId);
        $this->run("UPDATE company_profiles SET {$column} = :p WHERE organization_id = :org", ['p' => $path, 'org' => $orgId]);
    }
}
