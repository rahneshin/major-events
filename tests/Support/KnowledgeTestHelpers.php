<?php

use App\Enums\OrgRole;
use App\Models\KnowledgeSource;
use App\Models\Organization;
use App\Models\User;
use App\Services\Knowledge\KnowledgeChecklist;
use App\Services\Knowledge\KnowledgeSourceService;
use App\Services\OrganizationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Helper های تست Step 15 (پیشوند `kn_`). هر فایل تست آن را `require_once` می‌کند
 * تا تنها هم قابل اجرا باشد. همه‌ی فایل‌های نمونه در همین تست‌ها ساخته می‌شوند.
 */
function kn_xml(string $value): string
{
    return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

/** @param  array<string, string>  $entries */
function kn_zip(array $entries): string
{
    $path = sys_get_temp_dir() . '/kn_' . bin2hex(random_bytes(8)) . '.zip';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

    foreach ($entries as $name => $content) {
        $zip->addFromString($name, $content);
    }

    $zip->close();

    return $path;
}

/**
 * @param  list<array{0: string, 1: mixed}>|null  $blocks  h1 | h2 | p | tbl
 */
function kn_docx_path(?array $blocks = null): string
{
    $blocks ??= [
        ['h1', 'Chapter 1 Event Basics'],
        ['p', 'Sponsorship and budget planning for the event. ' . Str::random(12)],
    ];

    $body = '';

    foreach ($blocks as [$type, $value]) {
        if ($type === 'tbl') {
            $rows = '';
            foreach ($value as $row) {
                $cells = '';
                foreach ($row as $cell) {
                    $cells .= '<w:tc><w:p><w:r><w:t>' . kn_xml((string) $cell) . '</w:t></w:r></w:p></w:tc>';
                }
                $rows .= '<w:tr>' . $cells . '</w:tr>';
            }
            $body .= '<w:tbl>' . $rows . '</w:tbl>';

            continue;
        }

        $style = match ($type) {
            'h1' => '<w:pPr><w:pStyle w:val="Heading1"/></w:pPr>',
            'h2' => '<w:pPr><w:pStyle w:val="Heading2"/></w:pPr>',
            default => '',
        };

        $body .= '<w:p>' . $style . '<w:r><w:t xml:space="preserve">' . kn_xml((string) $value) . '</w:t></w:r></w:p>';
    }

    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>' . $body . '</w:body></w:document>';

    return kn_zip(['word/document.xml' => $xml]);
}

/** @param  list<array{title: string, body?: list<string>, notes?: string}>  $slides */
function kn_pptx_path(array $slides): string
{
    $ns = 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" '
        . 'xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main" '
        . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
    $para = fn (string $t) => '<a:p><a:r><a:t>' . kn_xml($t) . '</a:t></a:r></a:p>';
    $shape = fn (string $type, array $lines) => '<p:sp><p:nvSpPr><p:cNvPr id="1" name="s"/><p:cNvSpPr/><p:nvPr><p:ph type="' . $type . '"/></p:nvPr></p:nvSpPr>'
        . '<p:spPr/><p:txBody><a:bodyPr/>' . implode('', array_map($para, $lines)) . '</p:txBody></p:sp>';

    $ids = '';
    $rels = '';
    $entries = [];

    foreach (array_values($slides) as $i => $slide) {
        $n = $i + 1;
        $ids .= '<p:sldId id="' . (255 + $n) . '" r:id="rId' . $n . '"/>';
        $rels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slide" Target="slides/slide' . $n . '.xml"/>';

        $shapes = $shape('title', [$slide['title']]) . $shape('body', $slide['body'] ?? []);
        $entries["ppt/slides/slide{$n}.xml"] = '<?xml version="1.0" encoding="UTF-8"?><p:sld ' . $ns . '><p:cSld><p:spTree>' . $shapes . '</p:spTree></p:cSld></p:sld>';

        if (isset($slide['notes'])) {
            $entries["ppt/slides/_rels/slide{$n}.xml.rels"] = '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/notesSlide" Target="../notesSlides/notesSlide' . $n . '.xml"/></Relationships>';
            $entries["ppt/notesSlides/notesSlide{$n}.xml"] = '<?xml version="1.0" encoding="UTF-8"?><p:notes ' . $ns . '><p:cSld><p:spTree>'
                . $shape('body', [$slide['notes']]) . '</p:spTree></p:cSld></p:notes>';
        }
    }

    $entries['ppt/presentation.xml'] = '<?xml version="1.0" encoding="UTF-8"?><p:presentation ' . $ns . '><p:sldIdLst>' . $ids . '</p:sldIdLst></p:presentation>';
    $entries['ppt/_rels/presentation.xml.rels'] = '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>';

    return kn_zip($entries);
}

/** @param  array<string, list<list<mixed>>>  $sheets */
function kn_xlsx_path(array $sheets): string
{
    $spreadsheet = new Spreadsheet;
    $index = 0;

    foreach ($sheets as $title => $rows) {
        $sheet = $index === 0 ? $spreadsheet->getActiveSheet() : $spreadsheet->createSheet();
        $sheet->setTitle((string) $title);
        $sheet->fromArray($rows, null, 'A1');
        $index++;
    }

    $path = sys_get_temp_dir() . '/kn_' . bin2hex(random_bytes(8)) . '.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    return $path;
}

function kn_text_path(string $content, string $extension = 'txt'): string
{
    $path = sys_get_temp_dir() . '/kn_' . bin2hex(random_bytes(8)) . '.' . $extension;
    file_put_contents($path, $content);

    return $path;
}

function kn_file(string $path, string $name): UploadedFile
{
    return new UploadedFile($path, $name, null, null, true);
}

function kn_org(User $owner, string $name = 'باشگاه نمونه'): Organization
{
    return app(OrganizationService::class)->create($owner, ['name' => $name, 'type' => 'club']);
}

function kn_join(Organization $org, User $user, OrgRole $role): void
{
    $org->members()->attach($user->id, ['role' => $role->value, 'joined_at' => now()]);
}

/** منبع پردازش‌شده (پردازش همزمان) با یک فایل DOCX نمونه */
function kn_source(User $actor, ?Organization $organization = null, ?array $blocks = null, array $meta = []): KnowledgeSource
{
    return app(KnowledgeSourceService::class)->upload(
        $actor,
        kn_file(kn_docx_path($blocks), 'book.docx'),
        $meta + ['title' => 'منبع نمونه'],
        $organization,
    );
}

/** مشخصات و چک‌لیست را کامل و همه‌ی صفحه‌های پرچم‌دار را بررسی می‌کند تا منبع قابل تأیید شود */
function kn_make_approvable(KnowledgeSource $source, User $actor): KnowledgeSource
{
    $service = app(KnowledgeSourceService::class);

    $service->updateMetadata($source, $actor, [
        'title' => $source->title,
        'license_status' => 'owned',
        'authority_level' => 'B',
    ]);

    foreach (app(KnowledgeChecklist::class)->manualKeys() as $key) {
        $service->setChecklistItem($source, $actor, $key, true);
    }

    foreach ($source->pagesQuery()->needsReview()->pluck('id') as $id) {
        $service->markPageReviewed($source, $actor, (int) $id);
    }

    return $source->refresh();
}
