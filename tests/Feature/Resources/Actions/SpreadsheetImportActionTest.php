<?php

declare(strict_types=1);

namespace Agenciafmd\Admix\Tests\Feature\Resources\Actions;

use Agenciafmd\Admix\Resources\Actions\SpreadsheetImportAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\ODS\Writer as OdsWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Tests\TestCase;

pest()->extend(TestCase::class);

function temporaryUpload(string $fileName, string $content): TemporaryUploadedFile
{
    $path = TemporaryUploadedFile::generateHashNameWithOriginalNameEmbedded(UploadedFile::fake()->create($fileName));
    FileUploadConfiguration::storage()->put(FileUploadConfiguration::path($path), $content);

    return TemporaryUploadedFile::createFromLivewire($path);
}

function spreadsheetContent(string $extension): string
{
    $spreadsheetPath = tempnam(sys_get_temp_dir(), 'spreadsheet') . '.' . $extension;
    $writer = $extension === 'ods' ? new OdsWriter() : new XlsxWriter();
    $writer->openToFile($spreadsheetPath);
    $writer->addRows([
        Row::fromValues(['Nome', 'Quantidade']),
        Row::fromValues(['Caneca, azul', 301]),
    ]);
    $writer->close();

    $content = (string) file_get_contents($spreadsheetPath);
    File::delete($spreadsheetPath);

    return $content;
}

it('reads the first sheet of a spreadsheet as csv', function (string $extension): void {
    $stream = SpreadsheetImportAction::make()
        ->getUploadedFileStream(temporaryUpload('produtos.' . $extension, spreadsheetContent($extension)));

    expect(stream_get_contents($stream))->toBe("Nome,Quantidade\n\"Caneca, azul\",301\n");
})->with(['xlsx', 'ods']);

it('keeps reading csv files as they are', function (): void {
    $stream = SpreadsheetImportAction::make()
        ->getUploadedFileStream(temporaryUpload('produtos.csv', "Nome,Quantidade\nCaneca,301\n"));

    expect(stream_get_contents($stream))->toBe("Nome,Quantidade\nCaneca,301\n");
});

it('accepts spreadsheet extensions in the file validation', function (): void {
    expect(SpreadsheetImportAction::make()->getFileValidationRules())
        ->toContain('extensions:csv,txt,xlsx,ods')
        ->not->toContain('extensions:csv,txt');
});
