<?php

namespace App\Exports;

use App\Models\BulkRevertSession;
use App\Services\BulkRevertService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

/** مستفيدو عملية جماعية: القيم قبلها وبعدها والآن، وحالة كل منهم عند التراجع */
class BulkRevertSessionExport implements FromArray, WithHeadings, ShouldAutoSize, WithTitle, WithEvents
{
    public function __construct(private BulkRevertSession $session, private Collection $rows) {}

    public function title(): string
    {
        return "العملية {$this->session->id}";
    }

    public function headings(): array
    {
        $headings = ['رقم الإضبارة', 'الاسم', 'الحالة'];
        foreach ($this->rows->first()['changes'] ?? [] as $change) {
            array_push($headings, "{$change['label']} — قبل العملية", "{$change['label']} — بعد العملية", "{$change['label']} — الآن");
        }

        return $headings;
    }

    public function array(): array
    {
        return $this->rows->map(function (array $row) {
            $line = [$row['dossier'], $row['name'], BulkRevertService::STATUS_LABELS[$row['status']] ?? $row['status']];
            foreach ($row['changes'] as $change) {
                array_push($line, $change['before'], $change['after'] ?? '—', $change['now']);
            }

            return $line;
        })->all();
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->setRightToLeft(true);
                $sheet->getStyle('1:1')->getFont()->setBold(true);
                $sheet->freezePane('A2');
            },
        ];
    }
}
