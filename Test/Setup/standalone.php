<?php

declare(strict_types=1);
require __DIR__ . '/../../Model/Setup/CsvRates.php';
$reader = new \KramKit\EuVat\Model\Setup\CsvRates();
$path = tempnam(sys_get_temp_dir(), 'vat');

try {
    file_put_contents($path, "country,standard,reduced\nDE,19,7\nFR,20.0,5.5\n");
    $rows = $reader->read($path);
    if ($rows['DE']['standard'] !== '19.0000' || $rows['FR']['reduced'] !== '5.5000') {
        throw new RuntimeException('Unexpected valid CSV result');
    }
    foreach (["country,standard,reduced\nDE,101,7\n", "country,standard,reduced\nDE,19,7\nDE,19,7\n", "country,standard,reduced\nUS,1,1\n", "country,standard,reduced\nDE,19\n"] as $bad) {
        file_put_contents($path, $bad);
        $rejected = false;

        try {
            $reader->read($path);
        } catch (InvalidArgumentException $e) {
            $rejected = true;
        }
        if (!$rejected) {
            throw new RuntimeException('Invalid CSV accepted');
        }
    }
    echo "Setup CSV fixtures passed\n";
} finally {
    unlink($path);
}
