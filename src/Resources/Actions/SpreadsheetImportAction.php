<?php

declare(strict_types=1);

namespace Agenciafmd\Admix\Resources\Actions;

use DateTimeInterface;
use Filament\Actions\ImportAction;
use Filament\Forms\Components\FileUpload;
use Illuminate\Support\Facades\File;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use OpenSpout\Reader\ODS\Reader as OdsReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Override;

/**
 * ImportAction que aceita, além do csv, planilhas xlsx e ods: a primeira aba é convertida em csv antes da leitura.
 */
final class SpreadsheetImportAction extends ImportAction
{
    /**
     * @var array<string, string>
     */
    private const array SPREADSHEET_TYPES = [
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
    ];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('Import'));

        $schema = $this->schema;

        $this->schema(function () use ($schema): array {
            /** @var array<mixed> $components */
            $components = $this->evaluate($schema);

            foreach ($components as $component) {
                if ($component instanceof FileUpload && $component->getName() === 'file') {
                    $component
                        ->placeholder(__('Upload a CSV, XLSX or ODS file'))
                        ->acceptedFileTypes([
                            ...$component->getAcceptedFileTypes() ?? [],
                            ...array_values(self::SPREADSHEET_TYPES),
                        ]);
                }
            }

            return $components;
        });
    }

    /**
     * @return resource|false
     */
    #[Override]
    public function getUploadedFileStream(TemporaryUploadedFile $file): mixed
    {
        $extension = str($file->getClientOriginalExtension())->lower()->toString();

        if (! array_key_exists($extension, self::SPREADSHEET_TYPES)) {
            return parent::getUploadedFileStream($file);
        }

        return $this->convertToCsv($file, $extension);
    }

    /**
     * @return array<mixed>
     */
    #[Override]
    public function getFileValidationRules(): array
    {
        return array_map(
            static fn (mixed $rule): mixed => $rule === 'extensions:csv,txt'
                ? 'extensions:csv,txt,' . implode(',', array_keys(self::SPREADSHEET_TYPES))
                : $rule,
            parent::getFileValidationRules(),
        );
    }

    /**
     * @return resource|false
     */
    private function convertToCsv(TemporaryUploadedFile $file, string $extension): mixed
    {
        $spreadsheetStream = $file->readStream();

        if (! is_resource($spreadsheetStream)) {
            return false;
        }

        $spreadsheetPath = tempnam(sys_get_temp_dir(), 'import') . '.' . $extension;
        file_put_contents($spreadsheetPath, $spreadsheetStream);
        fclose($spreadsheetStream);

        $reader = $extension === 'ods' ? new OdsReader() : new XlsxReader();
        $csvStream = fopen('php://temp', 'r+');

        try {
            $reader->open($spreadsheetPath);

            $sheets = $reader->getSheetIterator();
            $sheets->rewind();

            foreach ($sheets->current()->getRowIterator() as $row) {
                fputcsv($csvStream, array_map($this->cellToString(...), $row->toArray()), escape: '');
            }
        } finally {
            $reader->close();
            File::delete($spreadsheetPath);
        }

        rewind($csvStream);

        return $csvStream;
    }

    private function cellToString(mixed $value): string
    {
        return match (true) {
            is_float($value) && floor($value) === $value => (string) (int) $value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i:s'),
            is_scalar($value) => (string) $value,
            default => '',
        };
    }
}
