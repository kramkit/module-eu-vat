<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Setup;

class CsvRates
{
    private const COUNTRIES = ['AT','BE','BG','HR','CY','CZ','DK','EE','FI','FR','DE','GR','HU','IE','IT','LV','LT','LU','MT','NL','PL','PT','RO','SK','SI','ES','SE'];

    public function read(string $path): array
    {
        $f = @fopen($path, 'rb');
        if (!$f) {
            throw new \InvalidArgumentException('Cannot open CSV file.');
        }

        try {
            $head = fgetcsv($f, 0, ',', '"', '');
            if ($head !== ['country','standard','reduced']) {
                throw new \InvalidArgumentException('CSV header must be country,standard,reduced.');
            }
            $rows = [];
            while (($row = fgetcsv($f, 0, ',', '"', '')) !== false) {
                if (count($row) !== 3 || count($rows) >= 27) {
                    throw new \InvalidArgumentException('Invalid CSV row or too many rows.');
                }
                [$country,$standard,$reduced] = array_map('trim', $row);
                if (!in_array($country, self::COUNTRIES, true) || isset($rows[$country])) {
                    throw new \InvalidArgumentException('Unsupported or duplicate country: ' . $country);
                }
                foreach ([$standard,$reduced] as $rate) {
                    if (!preg_match('/\A(?:0|[1-9][0-9]?|100)(?:\.[0-9]{1,4})?\z/D', $rate) || (float)$rate > 100) {
                        throw new \InvalidArgumentException('Invalid percentage for ' . $country);
                    }
                }
                $rows[$country] = ['standard' => number_format((float)$standard, 4, '.', ''),'reduced' => number_format((float)$reduced, 4, '.', '')];
            }
            if (!$rows) {
                throw new \InvalidArgumentException('CSV contains no rates.');
            }

            return $rows;
        } finally {
            fclose($f);
        }
    }
}
