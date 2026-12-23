<?php
declare(strict_types=1);

final class CompanyProfile
{
    public const ISSUER = 1;
    public const PRIMARY_COLOUR = '#253b80';
    public const SECONDARY_COLOUR = '#5069a7';
    public const FIELDS = [
        'legal_name'=>['Legal name',200], 'display_name'=>['Display name',120],
        'registration_id'=>['Company registration ID',60], 'trn'=>['VAT registration number (TRN)',30],
        'brand_color'=>['Primary brand colour',7], 'secondary_brand_color'=>['Secondary brand colour',7],
        'street1'=>['Address line 1',180], 'street2'=>['Address line 2',180],
        'city'=>['City',100], 'region'=>['Emirate or state',100],
        'postal_code'=>['Postal code',30], 'country'=>['Country',100],
        'phone'=>['Phone',60], 'email'=>['Email',180], 'website'=>['Website',220], 'email_domain'=>['Email domain',180],
    ];

    public static function revision(PDO $pdo, ?int $id = null, bool $withLogo = false): ?array
    {
        $columns = 'id,company_id,details_json,logo_mime,saved_at' . ($withLogo ? ',logo_data' : '');
        $query = $pdo->prepare("SELECT {$columns} FROM company_profile_revisions WHERE company_id=?"
            . ($id === null ? ' ORDER BY id DESC LIMIT 1' : ' AND id=?'));
        $query->execute($id === null ? [self::ISSUER] : [self::ISSUER,$id]);
        $row = $query->fetch();
        if (!$row) return null;
        $row['details'] = json_decode($row['details_json'],true,512,JSON_THROW_ON_ERROR) + [
            'brand_color'=>self::PRIMARY_COLOUR, 'secondary_brand_color'=>self::SECONDARY_COLOUR,
        ];
        return $row;
    }

    public static function baseCurrency(PDO $pdo): string
    {
        return (string)$pdo->query('SELECT code FROM finance_currencies WHERE is_base=1 ORDER BY code LIMIT 1')->fetchColumn();
    }

    public static function save(PDO $pdo, int $version, array $input, ?array $file, bool $removeLogo, int $actor): int
    {
        $details = [];
        foreach (self::FIELDS as $key => [$label,$length]) {
            $value = $input[$key] ?? ($key === 'secondary_brand_color' ? self::SECONDARY_COLOUR : '');
            if (!is_string($value) || mb_strlen(trim($value)) > $length) {
                throw new DomainException('Check ' . strtolower($label) . '.');
            }
            $details[$key] = trim($value);
        }
        if (!$details['legal_name'] || !$details['display_name'] || !$details['country']) {
            throw new DomainException('Enter the legal name, display name and country.');
        }
        if (($details['email'] && !filter_var($details['email'],FILTER_VALIDATE_EMAIL))
            || ($details['website'] && (!filter_var($details['website'],FILTER_VALIDATE_URL)
                || !in_array(strtolower(parse_url($details['website'],PHP_URL_SCHEME) ?? ''),['https','http'],true)))
            || ($details['email_domain'] && !filter_var($details['email_domain'],FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME))
            || !preg_match('/^#[0-9a-f]{6}$/iD',$details['brand_color'])
            || !preg_match('/^#[0-9a-f]{6}$/iD',$details['secondary_brand_color'])
            || ($details['trn'] && !preg_match('/^[A-Z0-9][A-Z0-9 -]*$/iD',$details['trn']))) {
            throw new DomainException('Check the email, website, email domain, brand colour and tax registration number.');
        }
        $logo = self::uploadedLogo($file);
        if ($logo && $removeLogo) throw new DomainException('Choose either a new logo or removal.');
        $pdo->beginTransaction();
        try {
            $pdo->query('SELECT id FROM companies WHERE id=1 FOR UPDATE')->fetchColumn();
            $prior = self::revision($pdo,null,true);
            if (!$prior || (int)$prior['id'] !== $version) {
                throw new DomainException('Company settings changed. Reload the page before saving.');
            }
            [$mime,$bytes] = $removeLogo ? [null,null] : ($logo ?? [$prior['logo_mime'],$prior['logo_data']]);
            if ($details === $prior['details'] && $mime === $prior['logo_mime'] && $bytes === $prior['logo_data']) {
                $pdo->commit();
                return $version;
            }
            $pdo->prepare('INSERT INTO company_profile_revisions(company_id,details_json,logo_mime,logo_data,saved_by,saved_at)
                VALUES(?,?,?,?,?,NOW())')->execute([self::ISSUER,json_encode($details,JSON_THROW_ON_ERROR),$mime,$bytes,$actor]);
            $id = (int)$pdo->lastInsertId();
            activity($pdo,'company_profile',self::ISSUER,'Company settings updated',
                ['revision_id'=>$version],['revision_id'=>$id]);
            $pdo->commit();
            return $id;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    private static function uploadedLogo(?array $file): ?array
    {
        if (!$file || ($file['error'] ?? null) === UPLOAD_ERR_NO_FILE) return null;
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])
            || $file['size'] > 1_500_000) {
            throw new DomainException('Upload a PNG or JPEG up to 1.5 MB.');
        }
        $image = @getimagesize($file['tmp_name']);
        if (!$image || !in_array($image['mime'],['image/png','image/jpeg'],true)
            || $image[0] > 2500 || $image[1] > 2500) {
            throw new DomainException('Choose a PNG or JPEG no larger than 2,500 pixels on either side.');
        }
        $bytes = file_get_contents($file['tmp_name']);
        if ($bytes === false) throw new DomainException('The uploaded logo could not be read.');
        return [$image['mime'],$bytes];
    }

    public static function logoUri(array $revision): ?string
    {
        if (!$revision['logo_data'] || !in_array($revision['logo_mime'],['image/png','image/jpeg'],true)) return null;
        return 'data:' . $revision['logo_mime'] . ';base64,' . base64_encode($revision['logo_data']);
    }

    public static function quotationFields(array $revision): array
    {
        $details = $revision['details'];
        $region = $details['region'] !== $details['city'] ? $details['region'] : '';
        return [
            'company'=>$details['legal_name'], 'company_email'=>$details['email'], 'company_phone'=>$details['phone'],
            'company_address'=>implode(', ',array_filter([
                $details['street1'],$details['street2'],$details['city'],$region,$details['postal_code'],$details['country']
            ])),
            'company_trn'=>$details['trn'],
        ];
    }
}
