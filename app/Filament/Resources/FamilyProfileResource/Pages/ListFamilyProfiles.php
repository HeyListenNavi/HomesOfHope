<?php

namespace App\Filament\Resources\FamilyProfileResource\Pages;

use App\Exports\FamilyProfileTemplateExport;
use App\Filament\Resources\FamilyProfileResource;
use App\Imports\FamilyProfileImport;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class ListFamilyProfiles extends ListRecords
{
    protected static string $resource = FamilyProfileResource::class;

    /** @var array<int, array{type: string, name: string, identifier: string, reason: string}> */
    public array $skippedImportItems = [];

    protected function getHeaderActions(): array
    {
        return [
            Actions\ActionGroup::make([
                Actions\Action::make('download_template')
                    ->label('Descargar Plantilla')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('info')
                    ->action(fn () => Excel::download(new FamilyProfileTemplateExport, 'plantilla-familias.xlsx')),

                Actions\Action::make('import_data')
                    ->label('Importar Datos')
                    ->icon('heroicon-o-document-arrow-up')
                    ->color('success')
                    ->modalDescription('Sube el archivo Excel con las hojas "Familias completas" e "Integrantes". No se importan fotos ni documentos. Usa la hoja "Guia importacion" como referencia.')
                    ->form([
                        Forms\Components\FileUpload::make('attachment')
                            ->label('Archivo Excel')
                            ->disk('local')
                            ->directory('imports')
                            ->required(),
                    ])
                    ->action(function (array $data) {
                        $file = Storage::disk('local')->path($data['attachment']);

                        try {
                            $import = new FamilyProfileImport;
                            Excel::import($import, $file);

                            $skippedItems = $import->getSkippedItems();

                            if ($skippedItems !== []) {
                                $this->skippedImportItems = $skippedItems;
                                $this->replaceMountedAction('skippedImportSummary');
                            } else {
                                Notification::make()
                                    ->title('Importación finalizada con éxito')
                                    ->success()
                                    ->send();
                            }
                        } catch (\Throwable $e) {
                            Notification::make()
                                ->title('Error durante la importación')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
            ])
                ->label('Importar')
                ->icon('heroicon-m-arrow-up-tray')
                ->color('gray')
                ->outlined(),

            Actions\CreateAction::make(),
        ];
    }

    public function skippedImportSummaryAction(): Actions\Action
    {
        return Actions\Action::make('skippedImportSummary')
            ->modalHeading('Importación completada con registros omitidos')
            ->modalDescription('Los siguientes registros ya existían en el sistema (por CURP) y no se importaron. El resto de la información se importó correctamente.')
            ->modalIcon('heroicon-o-exclamation-triangle')
            ->modalIconColor('warning')
            ->modalContent(fn (): View => view('filament.family-profiles.skipped-import-modal', [
                'items' => $this->skippedImportItems,
            ]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Entendido')
            ->modalWidth('2xl');
    }
}
