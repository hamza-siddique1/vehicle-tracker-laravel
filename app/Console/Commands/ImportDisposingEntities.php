<?php

namespace App\Console\Commands;

use App\Models\NdtcDisposingEntity;
use Illuminate\Console\Command;
use ZipArchive;

class ImportDisposingEntities extends Command
{
    protected $signature = 'ndtc:import-disposing-entities {dir=storage/app/disposing_entities}';

    protected $description = 'Import disposing entities from the Copart/IAA xlsx files (first sheet, upsert by name)';

    public function handle(): int
    {
        $files = glob(base_path($this->argument('dir')) . '/*.xlsx');
        if (! $files) {
            $this->error('No .xlsx files found.');
            return self::FAILURE;
        }

        foreach ($files as $file) {
            $count = 0;
            foreach ($this->readRows($file) as $i => $r) {
                if ($i === 1 || empty($r['A'])) {
                    continue; // header / blank
                }
                NdtcDisposingEntity::updateOrCreate([
                    'name'      => $r['B'] ?? $r['A'], // company only, e.g. Copart
                    'state'     => $r['C'] ?? null,
                    'yard_name' => $r['D'] ?? null,
                ], [
                    'address_line_1' => $r['F'] ?? null,
                    'city'           => $r['G'] ?? null,
                    'zip'            => $r['H'] ?? null,
                    'phone_number'   => $r['K'] ?? null,
                ]);
                $count++;
            }
            $this->info(basename($file) . ": {$count} entities");
        }

        return self::SUCCESS;
    }

    /** @return array<int, array<string,string>> row number => [column letter => value] (first sheet only) */
    private function readRows(string $file): array
    {
        $zip = new ZipArchive();
        $zip->open($file);

        $strings = [];
        if ($xml = $zip->getFromName('xl/sharedStrings.xml')) {
            foreach (simplexml_load_string($xml)->si as $si) {
                $text = '';
                foreach ($si->xpath('.//*[local-name()="t"]') as $t) {
                    $text .= $t;
                }
                $strings[] = $text;
            }
        }

        $rows = [];
        foreach (simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'))->sheetData->row as $row) {
            foreach ($row->c as $c) {
                $v = (string) $c->v;
                if ($v === '') {
                    continue;
                }
                $v = (string) $c['t'] === 's' ? $strings[(int) $v] : $v;
                $rows[(int) $row['r']][preg_replace('/\d+/', '', (string) $c['r'])] = trim($v);
            }
        }
        $zip->close();

        return $rows;
    }
}
