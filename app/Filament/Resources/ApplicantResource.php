<?php

namespace App\Filament\Resources;

use App\Enums\ApplicantGender;
use App\Enums\ApplicantStatus;
use App\Enums\RejectionReason;
use App\Enums\TagType;
use App\Filament\Resources\ApplicantResource\Pages;
use App\Filament\Resources\ApplicantResource\RelationManagers;
use App\Models\Applicant;
use App\Models\Question;
use App\Models\Tag;
use App\Services\Applicant\ApplicantService;
use Filament\Forms;
use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Group;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontFamily;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ApplicantResource extends Resource
{
    protected static ?string $model = Applicant::class;

    protected static ?string $modelLabel = 'Aplicante';

    protected static ?string $pluralModelLabel = 'Aplicantes';

    protected static ?string $navigationIcon = 'heroicon-o-user-circle';

    protected static ?string $recordTitleAttribute = 'applicant_name';

    public static function getGloballySearchableAttributes(): array
    {
        return ['applicant_name', 'curp', 'chat_id'];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record->applicant_name ?? "Aplicante sin nombre ({$record->chat_id})";
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return [
            'CURP' => $record->curp ?? 'N/A',
            'Teléfono' => str_starts_with($record->chat_id, '521') ? substr($record->chat_id, 3) : $record->chat_id,
            'Estatus' => $record->process_status?->getLabel() ?? match ($record->process_status) {
                'in_progress' => 'En Progreso',
                'approved' => 'Aprobado',
                'staff_approved' => 'Aprobado por Staff',
                'rejected' => 'Rechazado',
                'staff_rejected' => 'Rechazado por Staff',
                'requires_revision' => 'Requiere Revisión',
                'canceled' => 'Cancelado',
                default => 'Otro',
            },
        ];
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Grid::make(3)
                    ->schema([
                        Group::make()
                            ->columnSpan(2)
                            ->schema([
                                Forms\Components\Section::make('Datos Personales')
                                    ->description('Información de identificación del aplicante.')
                                    ->icon('heroicon-m-identification')
                                    ->columns(2)
                                    ->schema([
                                        Forms\Components\TextInput::make('applicant_name')
                                            ->label('Nombre Completo')
                                            ->prefixIcon('heroicon-m-user')
                                            ->maxLength(255),

                                        Forms\Components\TextInput::make('curp')
                                            ->label('CURP')
                                            ->prefixIcon('heroicon-m-finger-print')
                                            ->maxLength(18)
                                            ->formatStateUsing(fn (?string $state) => strtoupper($state)),

                                        Forms\Components\TextInput::make('chat_id')
                                            ->label('Número de Telefono')
                                            ->required()
                                            ->unique(ignoreRecord: true)
                                            ->tel()
                                            ->prefixIcon('heroicon-m-phone')
                                            ->helperText('Incluye el código del país completo. Para México usa 521 seguido del número')
                                            ->formatStateUsing(function ($state, string $operation) {
                                                if (! $state) {
                                                    return '-';
                                                }
                                                if ($operation !== 'view') {
                                                    return $state;
                                                }

                                                return str_starts_with($state, '521') ? substr($state, 3) : $state;
                                            }),

                                        Forms\Components\Select::make('gender')
                                            ->label('Género')
                                            ->options(ApplicantGender::class)
                                            ->native(false),
                                    ]),

                                Forms\Components\Section::make('Seguimiento')
                                    ->description('Control de la etapa actual del bot.')
                                    ->hidden(fn (string $operation) => $operation === 'create')
                                    ->columns(1)
                                    ->schema([
                                        Forms\Components\Select::make('current_stage_id')
                                            ->relationship('currentStage', 'name')
                                            ->label('Etapa Actual')
                                            ->native(false)
                                            ->live()
                                            ->afterStateUpdated(fn (callable $set) => $set('current_question_id', null)),

                                        Forms\Components\Select::make('current_question_id')
                                            ->label('Pregunta Actual')
                                            ->native(false)
                                            ->options(function (Get $get) {
                                                $stageId = $get('current_stage_id');
                                                if (! $stageId) {
                                                    return [];
                                                }

                                                return Question::where('stage_id', $stageId)->pluck('question_text', 'id');
                                            }),
                                    ]),

                                Forms\Components\Section::make('Etiquetas')
                                    ->icon('heroicon-m-tag')
                                    ->visible(fn (string $operation, Get $get) => $operation === 'edit' || $operation === 'create' || ! empty($get('tags')))
                                    ->schema([
                                        Forms\Components\CheckboxList::make('tags')
                                            ->label('Lista de Etiquetas')
                                            ->relationship('tags', 'name', modifyQueryUsing: fn (Builder $query) => $query->where('type', TagType::Applicant))
                                            ->searchable()
                                            ->bulkToggleable()
                                            ->columns(4)
                                            ->live()
                                            ->options(fn () => Tag::applicant()->pluck('name', 'id'))
                                            ->columnSpanFull()
                                            ->visible(fn (string $operation) => $operation === 'edit' || $operation === 'create'),

                                        Forms\Components\Placeholder::make('tags_preview')
                                            ->label('Lista de Etiquetas')
                                            ->visible(fn (string $operation) => $operation === 'view')
                                            ->content(function (Get $get) {
                                                $tagIds = $get('tags');
                                                if (empty($tagIds)) {
                                                    return null;
                                                }

                                                $tags = Tag::findMany($tagIds);

                                                return view('forms.components.tags-preview', [
                                                    'tags' => $tags,
                                                ]);
                                            })
                                            ->columnSpanFull(),
                                    ])
                                    ->collapsible(),
                            ]),
                        Group::make()
                            ->columnSpan(1)
                            ->schema([
                                Forms\Components\Section::make('Estado del Proceso')
                                    ->description('Gestión del grupo y estatus actual.')
                                    ->icon('heroicon-m-clipboard-document-check')
                                    ->columns(1)
                                    ->schema([
                                        Forms\Components\ToggleButtons::make('process_status')
                                            ->label('Estatus')
                                            ->options(ApplicantStatus::class)
                                            ->disabled()
                                            ->inline()
                                            ->live(),

                                        Forms\Components\Select::make('group_id')
                                            ->relationship(
                                                'group',
                                                'name',
                                                modifyQueryUsing: fn (Builder $query, Get $get) => $query
                                                    ->enrollable()
                                                    ->orWhere('id', $get('group_id')),
                                            )
                                            ->label('Grupo Asignado')
                                            ->searchable()
                                            ->preload()
                                            ->prefixIcon('heroicon-m-user-group')
                                            ->disabled(fn (Get $get) => ! in_array($get('process_status'), [ApplicantStatus::Approved->value, ApplicantStatus::StaffApproved->value]))
                                            ->helperText(fn (Get $get) => in_array($get('process_status'), [ApplicantStatus::Approved->value, ApplicantStatus::StaffApproved->value]) ? 'Solo aplicantes aprobados pueden tener grupo.' : null),

                                        Forms\Components\TextInput::make('currentAttendance.attendance_code')
                                            ->label('Código de Asistencia')
                                            ->prefixIcon('heroicon-m-qr-code')
                                            ->readOnly()
                                            ->disabled()
                                            ->visible(fn ($record) => $record?->currentAttendance !== null)
                                            ->afterStateHydrated(function (Forms\Components\TextInput $component, $record) {
                                                $component->state($record?->currentAttendance?->attendance_code);
                                            })
                                            ->suffixAction(
                                                Action::make('copy')
                                                    ->icon('heroicon-m-clipboard')
                                                    ->alpineClickHandler(
                                                        fn ($state) => "window.navigator.clipboard.writeText('$state'); \$tooltip('Copied to clipboard', { timeout: 1500 });"
                                                    )
                                            ),

                                        Forms\Components\Placeholder::make('last_edited_by_name')
                                            ->label('Última edición por')
                                            ->content(fn (Applicant $record): ?string => $record->last_edited_by_name)
                                            ->visible(fn (string $operation) => in_array($operation, ['edit', 'view'])),

                                        Forms\Components\Section::make('Detalles de Rechazo')
                                            ->icon('heroicon-m-x-circle')
                                            ->collapsed()
                                            ->hidden(fn (Get $get) => ! in_array($get('process_status'), [ApplicantStatus::Rejected->value, ApplicantStatus::StaffRejected->value]))
                                            ->schema([
                                                Forms\Components\Placeholder::make('rejection_reason')
                                                    ->label('Motivo')
                                                    ->content(function (?string $state, $record) {
                                                        return RejectionReason::tryFrom($record->rejection_reason)?->getLabel() ?? $record->rejection_reason ?? 'N/A';
                                                    }),
                                            ]),
                                    ]),
                            ]),
                    ]),

                Forms\Components\Actions::make([
                    Action::make('approveStage')
                        ->visible(fn (?Applicant $record) => auth()->user()->can('applicant.update')
                            && $record !== null
                            && ! in_array($record->process_status, [
                                ApplicantStatus::Approved,
                                ApplicantStatus::StaffApproved,
                            ]))
                        ->label('Aprobar etapa')
                        ->icon('heroicon-o-check-circle')
                        ->color('primary')
                        ->tooltip('Avanza al aplicante a la siguiente etapa del proceso y le envía la siguiente pregunta por WhatsApp.')
                        ->requiresConfirmation()
                        ->modalHeading('Pasar a la siguiente etapa')
                        ->modalDescription("¿Estás seguro de aprobar a este aplicante? Esta acción no se puede deshacer.\nRecuerda que si han pasado 24 horas desde la última interacción del aplicante con el bot se cobrara este mensaje")
                        ->modalSubmitActionLabel('Sí, aprobar!')
                        ->action(fn (Applicant $record, ApplicantService $applicantService) => $applicantService->approveStage($record)),

                    Action::make('approveFinal')
                        ->visible(fn (?Applicant $record) => auth()->user()->can('applicant.update')
                            && $record !== null
                            && ! in_array($record->process_status, [ApplicantStatus::StaffApproved], true))
                        ->label('Aprobar definitivamente')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->tooltip('Aprueba al aplicante de forma definitiva y le envía el enlace de selección de grupo por WhatsApp.')
                        ->requiresConfirmation()
                        ->modalHeading('Aprobar aplicante')
                        ->modalDescription("Esta acción marcará al aplicante como aprobado y le enviará el enlace para la selección de grupo. ¿Estás seguro?\nRecuerda que si han pasado 24 horas desde la última interacción del aplicante con el bot se cobrara este mensaje")
                        ->action(fn (Applicant $record, ApplicantService $applicantService) => $applicantService->approveApplicantFinal($record)),

                    Action::make('approveSilent')
                        ->visible(fn (?Applicant $record) => auth()->user()->can('applicant.update')
                            && $record !== null
                            && ! in_array($record->process_status, [ApplicantStatus::StaffApproved], true))
                        ->label('Aprobar sin notificar')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->outlined()
                        ->tooltip('Solo cambia el estado a aprobado, sin enviar ningún mensaje por WhatsApp.')
                        ->requiresConfirmation()
                        ->modalHeading('Aprobar al aplicante (sin notificar)')
                        ->action(fn (Applicant $record, ApplicantService $applicantService) => $applicantService->setProcessStatusSilently($record, 'staff_approved')),

                    Action::make('rejectApplicant')
                        ->visible(fn (?Applicant $record) => auth()->user()->can('applicant.update')
                            && $record !== null
                            && ! in_array($record->process_status, [ApplicantStatus::StaffRejected], true))
                        ->label('Rechazar definitivamente')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->tooltip('Rechaza al aplicante y le envía el aviso de rechazo por WhatsApp.')
                        ->form(self::rejectFormSchema())
                        ->requiresConfirmation()
                        ->modalHeading('Rechazar al aplicante')
                        ->modalDescription("¿Estás seguro de rechazar a este aplicante?\nRecuerda que si han pasado 24 horas desde la última interacción del aplicante con el bot se cobrara este mensaje")
                        ->action(function (array $data, Applicant $record, ApplicantService $applicantService) {
                            $applicantService->rejectApplicant($record, self::resolveRejectionReason($data));
                        }),

                    Action::make('rejectSilent')
                        ->visible(fn (?Applicant $record) => auth()->user()->can('applicant.update')
                            && $record !== null
                            && ! in_array($record->process_status, [ApplicantStatus::StaffRejected], true))
                        ->label('Rechazar sin notificar')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->outlined()
                        ->tooltip('Solo cambia el estado a rechazado, sin enviar ningún mensaje por WhatsApp.')
                        ->requiresConfirmation()
                        ->modalHeading('Rechazar al aplicante (sin notificar)')
                        ->action(fn (Applicant $record, ApplicantService $applicantService) => $applicantService->setProcessStatusSilently($record, 'staff_rejected')),

                    Action::make('sendCustomMessage')
                        ->visible(fn (?Applicant $record) => auth()->user()->can('applicant.update')
                            && $record !== null)
                        ->label('Enviar mensaje personalizado')
                        ->icon('heroicon-o-chat-bubble-bottom-center-text')
                        ->color('info')
                        ->tooltip('Envía un mensaje de texto libre al aplicante por WhatsApp.')
                        ->form(self::customMessageFormSchema())
                        ->modalHeading('Enviar mensaje personalizado')
                        ->disabled(function (Applicant $applicant) {
                            $conversation = $applicant->conversation;
                            if (! $conversation) {
                                return true;
                            }

                            $last = $conversation->messages()->where('role', 'user')->latest('created_at')->first();
                            if (! $last) {
                                return true;
                            }

                            return $last->created_at->lt(now()->subHours(23));
                        })
                        ->action(function (array $data, Applicant $record, ApplicantService $applicantService) {
                            $applicantService->sendCustomMessage($record, $data['message']);
                        }),

                    Action::make('recontactApplicant')
                        ->visible(fn (?Applicant $record): bool => auth()->user()->can('applicant.update')
                            && $record !== null)
                        ->label('Recontactar')
                        ->icon('heroicon-o-chat-bubble-left-ellipsis')
                        ->color('info')
                        ->tooltip('Envía un mensaje de seguimiento al aplicante por WhatsApp (usa plantilla si han pasado más de 24 horas).')
                        ->form(self::recontactFormSchema())
                        ->modalHeading('Recontactar aplicante')
                        ->modalDescription("Se enviará un mensaje de seguimiento por WhatsApp al aplicante.\nRecuerda que si han pasado 24 horas desde la última interacción del aplicante con el bot se cobrará este mensaje.")
                        ->modalSubmitActionLabel('Enviar mensaje')
                        ->action(function (Action $action, array $data, Applicant $record, ApplicantService $applicantService): void {
                            $applicantService->recontactApplicant($record, $data['motivo'])
                                ? $action->success()
                                : $action->failure();
                        })
                        ->successNotificationTitle('Mensaje de recontacto enviado')
                        ->failureNotificationTitle('No se pudo enviar el mensaje de recontacto'),

                    Action::make('resendQuestion')
                        ->visible(fn (?Applicant $record) => auth()->user()->can('applicant.update')
                            && $record !== null
                            && ! in_array($record->process_status, [
                                ApplicantStatus::Approved,
                                ApplicantStatus::StaffApproved,
                                ApplicantStatus::Rejected,
                                ApplicantStatus::StaffRejected,
                            ]))
                        ->label('Reenviar pregunta actual')
                        ->icon('heroicon-o-question-mark-circle')
                        ->color('warning')
                        ->tooltip('Reenvía la pregunta actual del proceso por WhatsApp.')
                        ->requiresConfirmation()
                        ->modalHeading('Reenviar pregunta')
                        ->modalDescription("¿Estás seguro de reenviar la pregunta actual a este aplicante?\nRecuerda que si han pasado 24 horas desde la última interacción del aplicante con el bot se cobrara este mensaje")
                        ->action(fn (Applicant $record, ApplicantService $applicantService) => $applicantService->reSendCurrentQuestion($record)),

                    Action::make('resendGroupLink')
                        ->visible(fn (?Applicant $record) => auth()->user()->can('applicant.update')
                            && $record !== null
                            && in_array($record->process_status, [ApplicantStatus::Approved, ApplicantStatus::StaffApproved], true))
                        ->label('Reenviar enlace de grupo')
                        ->icon('heroicon-o-link')
                        ->color('warning')
                        ->tooltip('Reenvía el enlace de selección de grupo por WhatsApp. Solo aplica para aplicantes aprobados.')
                        ->requiresConfirmation()
                        ->modalHeading('Reenviar enlace de grupo')
                        ->modalDescription("¿Estás seguro de reenviar el enlace de selección de grupo a este aplicante?\nRecuerda que si han pasado 24 horas desde la última interacción del aplicante con el bot se cobrara este mensaje")
                        ->action(function (Action $action, Applicant $record, ApplicantService $applicantService) {
                            $applicantService->reSendGroupSelectionLink($record)
                                ? $action->success()
                                : $action->failure();
                        })
                        ->successNotificationTitle('Enlace reenviado')
                        ->failureNotificationTitle('No se reenvió el enlace, el aplicante no está aprobado'),

                    Action::make('restartApplicant')
                        ->visible(fn (?Applicant $record) => auth()->user()->can('applicant.delete')
                            && $record !== null
                        )
                        ->label('Reiniciar proceso')
                        ->icon('heroicon-o-arrow-path')
                        ->color('gray')
                        ->tooltip('Borra todas las respuestas y reinicia el proceso desde la primera etapa.')
                        ->requiresConfirmation()
                        ->modalHeading('Reiniciar proceso del aplicante')
                        ->modalDescription("¿Estás seguro de reiniciar el proceso de este aplicante? Se eliminarán todas las respuestas existentes.\nRecuerda que si han pasado 24 horas desde la última interacción del aplicante con el bot se cobrara este mensaje")
                        ->action(fn (Applicant $record, ApplicantService $applicantService) => $applicantService->resetApplicant($record)),
                ])->fullWidth()->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        $columns = [
            TextColumn::make('applicant_name')
                ->label('Nombre')
                ->searchable()
                ->sortable()
                ->description(function (Applicant $record): ?string {
                    if (in_array($record->process_status, [ApplicantStatus::Approved, ApplicantStatus::StaffApproved])) {
                        if ($record->group) {
                            return $record->group->name;
                        }

                        return 'Sin grupo asignado';
                    }

                    return null;
                }),

            TextColumn::make('chat_id')
                ->label('Número de Telefono')
                ->icon('heroicon-m-chat-bubble-left-right')
                ->searchable()
                ->formatStateUsing(function ($state) {
                    if (! $state) {
                        return '-';
                    }

                    return str_starts_with($state, '521') ? substr($state, 3) : $state;
                })
                ->url(fn ($state) => 'https://wa.me/'.$state)
                ->openUrlInNewTab()
                ->toggleable(),

            TextColumn::make('curp')
                ->label('CURP')
                ->fontFamily(FontFamily::Mono)
                ->formatStateUsing(fn (string $state) => strtoupper($state))
                ->color('gray')
                ->searchable()
                ->toggleable(),
        ];

        $dynamicQuestions = Question::orderBy('order', 'asc')->get();

        foreach ($dynamicQuestions->values() as $index => $question) {
            $columns[] =
            TextColumn::make('dynamic_question_'.$question->id)
                ->label($question->title ?? 'Pregunta '.($index + 1))
                ->size(TextColumn\TextColumnSize::ExtraSmall)
                ->formatStateUsing(fn (string $state) => self::extractLocationUrl($state) ? '📍 Ver en Mapa' : str($state)->limit(90))
                ->color(fn (string $state) => self::extractLocationUrl($state) ? 'primary' : null)
                ->url(fn (?string $state) => self::extractLocationUrl($state))
                ->openUrlInNewTab()
                ->state(function (Applicant $record) use ($question) {
                    $response = $record->responses->firstWhere('question_id', $question->id);

                    return $response ? $response->user_response : null;
                })
                ->placeholder('No respondida')
                ->limit(30)
                ->searchable(query: function (Builder $query, string $search) use ($question): Builder {
                    return $query->whereHas('responses', function (Builder $responseQuery) use ($question, $search) {
                        $responseQuery
                            ->where('question_id', $question->id)
                            ->where('user_response', 'like', "%{$search}%");
                    });
                })
                ->toggleable(isToggledHiddenByDefault: true);
        }

        array_push($columns,
            TextColumn::make('tags.name')
                ->label('Etiquetas')
                ->badge()
                ->color('primary')
                ->separator(',')
                ->toggleable(isToggledHiddenByDefault: true),

            TextColumn::make('currentStage.name')
                ->label('Etapa')
                ->badge()
                ->color('gray')
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),

            TextColumn::make('process_status')
                ->label('Estatus')
                ->badge()
                ->formatStateUsing(fn (ApplicantStatus $state): string => $state->getLabel())
                ->color(fn (ApplicantStatus $state): string => $state->getColor())
                ->icon(fn (ApplicantStatus $state): string => $state->getIcon())
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),

            TextColumn::make('created_at')
                ->label('Fecha de Registro')
                ->dateTime('d/m/Y h:i A')
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),

            TextColumn::make('updated_at')
                ->label('Última Actualización')
                ->dateTime('d/m/Y h:i A')
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),

            TextColumn::make('last_edited_by_name')
                ->label('Última edición por')
                ->toggleable(isToggledHiddenByDefault: true),
        );

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['responses', 'group', 'currentStage', 'tags', 'lastEditedBy']))
            ->paginated([10, 25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->paginated([25, 50, 100])
            ->defaultSort('created_at', 'desc')
            ->columns($columns)
            ->openRecordUrlInNewTab()
            ->filters([
                Tables\Filters\SelectFilter::make('tags')
                    ->label('Filtrar por Etiquetas')
                    ->relationship('tags', 'name', modifyQueryUsing: fn (Builder $query) => $query->where('type', TagType::Applicant))
                    ->multiple()
                    ->preload(),

                Tables\Filters\SelectFilter::make('process_status')
                    ->label('Filtrar por Estatus')
                    ->options(ApplicantStatus::class),

                Tables\Filters\SelectFilter::make('current_stage_id')
                    ->label('Etapa del Bot')
                    ->relationship('currentStage', 'name')
                    ->preload(),

                Tables\Filters\SelectFilter::make('gender')
                    ->label('Género')
                    ->options(ApplicantGender::class),

                Tables\Filters\Filter::make('ai_not_responded_stale')
                    ->label('IA no ha respondido (+30 min)')
                    ->query(function (Builder $query) {
                        return $query->whereHas('conversation.latestMessage', function (Builder $q) {
                            $q->where('role', 'user')
                                ->where('created_at', '<=', now()->subMinutes(30));
                        });
                    })
                    ->indicator('IA Pendiente (>30m)'),

                Tables\Filters\Filter::make('approved_without_group')
                    ->label('Aprobados sin grupo')
                    ->query(function (Builder $query) {
                        return $query->whereIn('process_status', [ApplicantStatus::Approved->value, ApplicantStatus::StaffApproved->value])
                            ->whereNull('group_id');
                    })
                    ->indicator('Aprobados sin grupo'),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\ViewAction::make()->color('gray'),
                    Tables\Actions\EditAction::make()->color('primary'),
                    Tables\Actions\Action::make('createFamilyProfile')
                        ->label('Crear Perfil Familiar')
                        ->icon('heroicon-o-user-plus')
                        ->color('success')
                        ->url(fn (Applicant $record): string => URL::signedRoute('applicant.create-profile', ['applicant' => $record->id]))
                        ->openUrlInNewTab(),
                    Tables\Actions\DeleteAction::make(),
                ]),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make(self::getTableBulkActions()),
            ]);
    }

    /**
     * @return array<int, Forms\Components\Component>
     */
    private static function rejectFormSchema(): array
    {
        return [
            Forms\Components\Select::make('predefined_reason')
                ->label('Motivo de rechazo')
                ->options(function (): array {
                    return collect(RejectionReason::cases())
                        ->mapWithKeys(fn (RejectionReason $reason): array => [$reason->value => $reason->getLabel()])
                        ->put('other', 'Otro (Especificar)')
                        ->all();
                })
                ->required()
                ->native(false)
                ->live(),

            Forms\Components\Textarea::make('reason')
                ->label('Especificar razón')
                ->required(fn (Get $get): bool => $get('predefined_reason') === 'other')
                ->visible(fn (Get $get): bool => $get('predefined_reason') === 'other')
                ->rows(3)
                ->autoSize()
                ->placeholder('Escribe la razón detallada...'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function resolveRejectionReason(array $data): string
    {
        return $data['predefined_reason'] === 'other'
            ? (string) $data['reason']
            : (string) $data['predefined_reason'];
    }

    /**
     * @return array<int, Forms\Components\Component>
     */
    private static function customMessageFormSchema(): array
    {
        return [
            Forms\Components\Textarea::make('message')
                ->label('Mensaje')
                ->required()
                ->rows(5)
                ->placeholder('Escribe tu mensaje aquí...'),
        ];
    }

    /**
     * @return array<int, Forms\Components\Component>
     */
    private static function recontactFormSchema(): array
    {
        return [
            Forms\Components\Textarea::make('motivo')
                ->label('Motivo')
                ->required()
                ->rows(3)
                ->autoSize()
                ->placeholder('Escribe el motivo por el cual deseas recontactar a la familia...'),
        ];
    }

    /**
     * @return array<int, Tables\Actions\BulkAction>
     */
    private static function getTableBulkActions(): array
    {
        return [
            Tables\Actions\BulkAction::make('approveStage')
                ->visible(fn (): bool => auth()->user()->can('applicant.update'))
                ->label('Aprobar etapa')
                ->icon('heroicon-o-check-circle')
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading('Pasar a la siguiente etapa')
                ->modalDescription("¿Estás seguro de aprobar a los aplicantes seleccionados? Esta acción no se puede deshacer.\nRecuerda que si han pasado 24 horas desde la última interacción del aplicante con el bot se cobrará este mensaje.")
                ->modalSubmitActionLabel('Sí, aprobar!')
                ->deselectRecordsAfterCompletion()
                ->successNotificationTitle('Etapa aprobada para los aplicantes elegibles')
                ->action(function (Tables\Actions\BulkAction $action, Collection $records, ApplicantService $applicantService): void {
                    foreach ($records as $record) {
                        if (in_array($record->process_status, [ApplicantStatus::Approved, ApplicantStatus::StaffApproved], true)) {
                            continue;
                        }

                        $applicantService->approveStage($record);
                    }

                    $action->success();
                }),

            Tables\Actions\BulkAction::make('approveFinal')
                ->visible(fn (): bool => auth()->user()->can('applicant.update'))
                ->label('Aprobar definitivamente')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Aprobar aplicantes')
                ->modalDescription("Esta acción marcará a los aplicantes seleccionados como aprobados y les enviará el enlace para la selección de grupo. ¿Estás seguro?\nRecuerda que si han pasado 24 horas desde la última interacción del aplicante con el bot se cobrará este mensaje.")
                ->deselectRecordsAfterCompletion()
                ->successNotificationTitle('Aplicantes aprobados definitivamente')
                ->action(function (Tables\Actions\BulkAction $action, Collection $records, ApplicantService $applicantService): void {
                    foreach ($records as $record) {
                        if ($record->process_status === ApplicantStatus::StaffApproved) {
                            continue;
                        }

                        $applicantService->approveApplicantFinal($record);
                    }

                    $action->success();
                }),

            Tables\Actions\BulkAction::make('approveSilent')
                ->visible(fn (): bool => auth()->user()->can('applicant.update'))
                ->label('Aprobar sin notificar')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Aprobar aplicantes (sin notificar)')
                ->deselectRecordsAfterCompletion()
                ->successNotificationTitle('Aplicantes marcados como aprobados')
                ->action(function (Tables\Actions\BulkAction $action, Collection $records, ApplicantService $applicantService): void {
                    foreach ($records as $record) {
                        if ($record->process_status === ApplicantStatus::StaffApproved) {
                            continue;
                        }

                        $applicantService->setProcessStatusSilently($record, 'staff_approved');
                    }

                    $action->success();
                }),

            Tables\Actions\BulkAction::make('rejectApplicant')
                ->visible(fn (): bool => auth()->user()->can('applicant.update'))
                ->label('Rechazar definitivamente')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->form(self::rejectFormSchema())
                ->requiresConfirmation()
                ->modalHeading('Rechazar aplicantes')
                ->modalDescription("¿Estás seguro de rechazar a los aplicantes seleccionados?\nRecuerda que si han pasado 24 horas desde la última interacción del aplicante con el bot se cobrará este mensaje.")
                ->deselectRecordsAfterCompletion()
                ->successNotificationTitle('Aplicantes rechazados')
                ->action(function (Tables\Actions\BulkAction $action, Collection $records, array $data, ApplicantService $applicantService): void {
                    $reason = self::resolveRejectionReason($data);

                    foreach ($records as $record) {
                        if ($record->process_status === ApplicantStatus::StaffRejected) {
                            continue;
                        }

                        $applicantService->rejectApplicant($record, $reason);
                    }

                    $action->success();
                }),

            Tables\Actions\BulkAction::make('rejectSilent')
                ->visible(fn (): bool => auth()->user()->can('applicant.update'))
                ->label('Rechazar sin notificar')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('Rechazar aplicantes (sin notificar)')
                ->deselectRecordsAfterCompletion()
                ->successNotificationTitle('Aplicantes marcados como rechazados')
                ->action(function (Tables\Actions\BulkAction $action, Collection $records, ApplicantService $applicantService): void {
                    foreach ($records as $record) {
                        if ($record->process_status === ApplicantStatus::StaffRejected) {
                            continue;
                        }

                        $applicantService->setProcessStatusSilently($record, 'staff_rejected');
                    }

                    $action->success();
                }),

            Tables\Actions\BulkAction::make('sendCustomMessage')
                ->visible(fn (): bool => auth()->user()->can('applicant.update'))
                ->label('Enviar mensaje personalizado')
                ->icon('heroicon-o-chat-bubble-bottom-center-text')
                ->color('info')
                ->form(self::customMessageFormSchema())
                ->modalHeading('Enviar mensaje personalizado')
                ->modalDescription('Solo se enviará a los aplicantes con una sesión activa de WhatsApp (últimas 23 horas).')
                ->deselectRecordsAfterCompletion()
                ->successNotificationTitle('Mensaje personalizado procesado')
                ->action(function (Tables\Actions\BulkAction $action, Collection $records, array $data, ApplicantService $applicantService): void {
                    foreach ($records as $record) {
                        $applicantService->sendCustomMessage($record, $data['message']);
                    }

                    $action->success();
                }),

            Tables\Actions\BulkAction::make('recontactApplicant')
                ->visible(fn (): bool => auth()->user()->can('applicant.update'))
                ->label('Recontactar')
                ->icon('heroicon-o-chat-bubble-left-ellipsis')
                ->color('info')
                ->form(self::recontactFormSchema())
                ->modalHeading('Recontactar aplicantes')
                ->modalDescription("Se enviará un mensaje de seguimiento por WhatsApp a los aplicantes seleccionados.\nRecuerda que si han pasado 24 horas desde la última interacción del aplicante con el bot se cobrará este mensaje.")
                ->modalSubmitActionLabel('Enviar mensaje')
                ->deselectRecordsAfterCompletion()
                ->successNotificationTitle('Mensajes de recontacto enviados')
                ->action(function (Tables\Actions\BulkAction $action, Collection $records, array $data, ApplicantService $applicantService): void {
                    foreach ($records as $record) {
                        $applicantService->recontactApplicant($record, $data['motivo']);
                    }

                    $action->success();
                }),

            Tables\Actions\BulkAction::make('resendQuestion')
                ->visible(fn (): bool => auth()->user()->can('applicant.update'))
                ->label('Reenviar pregunta actual')
                ->icon('heroicon-o-question-mark-circle')
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading('Reenviar pregunta')
                ->modalDescription("¿Estás seguro de reenviar la pregunta actual a los aplicantes seleccionados?\nRecuerda que si han pasado 24 horas desde la última interacción del aplicante con el bot se cobrará este mensaje.")
                ->deselectRecordsAfterCompletion()
                ->successNotificationTitle('Pregunta reenviada a los aplicantes elegibles')
                ->action(function (Tables\Actions\BulkAction $action, Collection $records, ApplicantService $applicantService): void {
                    foreach ($records as $record) {
                        if (in_array($record->process_status, [
                            ApplicantStatus::Approved,
                            ApplicantStatus::StaffApproved,
                            ApplicantStatus::Rejected,
                            ApplicantStatus::StaffRejected,
                        ], true)) {
                            continue;
                        }

                        $applicantService->reSendCurrentQuestion($record);
                    }

                    $action->success();
                }),

            Tables\Actions\BulkAction::make('resendGroupLink')
                ->visible(fn (): bool => auth()->user()->can('applicant.update'))
                ->label('Reenviar enlace de grupo')
                ->icon('heroicon-o-link')
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading('Reenviar enlace de grupo')
                ->modalDescription("¿Estás seguro de reenviar el enlace de selección de grupo a los aplicantes aprobados seleccionados?\nRecuerda que si han pasado 24 horas desde la última interacción del aplicante con el bot se cobrará este mensaje.")
                ->deselectRecordsAfterCompletion()
                ->successNotificationTitle('Enlace reenviado a los aplicantes aprobados')
                ->action(function (Tables\Actions\BulkAction $action, Collection $records, ApplicantService $applicantService): void {
                    foreach ($records as $record) {
                        $applicantService->reSendGroupSelectionLink($record);
                    }

                    $action->success();
                }),

            Tables\Actions\BulkAction::make('restartApplicant')
                ->visible(fn (): bool => auth()->user()->can('applicant.delete'))
                ->label('Reiniciar proceso')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Reiniciar proceso de los aplicantes')
                ->modalDescription("¿Estás seguro de reiniciar el proceso de los aplicantes seleccionados? Se eliminarán todas las respuestas existentes.\nRecuerda que si han pasado 24 horas desde la última interacción del aplicante con el bot se cobrará este mensaje.")
                ->deselectRecordsAfterCompletion()
                ->successNotificationTitle('Proceso reiniciado para los aplicantes seleccionados')
                ->action(function (Tables\Actions\BulkAction $action, Collection $records, ApplicantService $applicantService): void {
                    foreach ($records as $record) {
                        $applicantService->resetApplicant($record);
                    }

                    $action->success();
                }),

            Tables\Actions\DeleteBulkAction::make()
                ->before(function (Collection $records): void {
                    foreach ($records as $record) {
                        if ($record->conversation) {
                            $record->conversation->delete();
                        }
                    }
                }),

            Tables\Actions\BulkAction::make('exportSelected')
                ->label('Exportar a CSV')
                ->icon('heroicon-m-arrow-down-tray')
                ->action(function (Collection $records): StreamedResponse {
                    return new StreamedResponse(function () use ($records): void {
                        $handle = fopen('php://output', 'w');
                        fputcsv($handle, ['Telefono', 'Nombre', 'CURP', 'Estatus']);

                        $records->each(function ($applicant) use ($handle): void {
                            fputcsv($handle, [
                                $applicant->chat_id,
                                $applicant->applicant_name,
                                $applicant->curp,
                                $applicant->process_status instanceof ApplicantStatus ? $applicant->process_status->value : $applicant->process_status,
                            ]);
                        });

                        fclose($handle);
                    }, 200, [
                        'Content-Type' => 'text/csv',
                        'Content-Disposition' => 'attachment; filename="aplicantes-export-'.now()->format('Y-m-d').'.csv"',
                    ]);
                }),
        ];
    }

    public static function extractLocationUrl(?string $state): ?string
    {
        if (empty($state)) {
            return null;
        }

        $cleanState = trim($state);

        // Notas de Vero real:

        // Match a un link de maps
        if (preg_match('/(https?:\/\/(www\.)?google\.[a-z.]+\/maps\/[^\s]+|https?:\/\/goo\.gl\/maps\/[^\s]+|https?:\/\/maps\.app\.goo\.gl\/[^\s]+)/i', $cleanState, $matches)) {
            return $matches[0];
        }

        // Match a coordenadas
        if (preg_match('/(?<![\d.\-+])[-+]?([1-8]?\d(\.\d+)?|90(\.0+)?),\s*[-+]?(180(\.0+)?|((1[0-7]\d)|([1-9]?\d))(\.\d+)?)(?![\d.])/', $cleanState, $matches)) {
            return 'https://maps.google.com/?q='.urlencode(trim($matches[0]));
        }

        // Match a Plus Code
        if (preg_match('/([23456789C][23456789CFGHJMPQRV][23456789CFGHJMPQRVWX]{6}\+[23456789CFGHJMPQRVWX]{2,7}|[23456789CFGHJMPQRVWX]{4,6}\+[23456789CFGHJMPQRVWX]{2,3})/i', $cleanState, $matches)) {
            return 'https://maps.google.com/?q='.urlencode($matches[0]);
        }

        return null;
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\ApplicantQuestionResponseRelationManager::class,
            RelationManagers\ConversationRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListApplicants::route('/'),
            'create' => Pages\CreateApplicant::route('/create'),
            'view' => Pages\ViewApplicant::route('/{record}'),
            'edit' => Pages\EditApplicant::route('/{record}/edit'),
        ];
    }
}
