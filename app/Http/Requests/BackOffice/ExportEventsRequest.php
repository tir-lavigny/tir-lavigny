<?php

namespace App\Http\Requests\BackOffice;

use App\Services\EventExportService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExportEventsRequest extends FormRequest
{
    /**
     * Open to everyone who can reach the back-office event list.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'year' => ['nullable', 'required_without_all:from,to', 'prohibits:from,to', 'integer', 'between:2000,2100'],
            'from' => ['nullable', 'required_with:to', 'date_format:Y-m-d'],
            'to' => ['nullable', 'required_with:from', 'date_format:Y-m-d', 'after_or_equal:from'],
            'format' => ['nullable', Rule::in(['csv', 'xlsx'])],
            'columns' => ['nullable', 'array'],
            'columns.*' => ['string', 'distinct', Rule::in(array_keys(EventExportService::COLUMNS))],
            'extra_columns' => ['nullable', 'array', 'max:20'],
            'extra_columns.*.header' => ['required', 'string', 'max:100'],
            'extra_columns.*.width' => ['nullable', 'numeric', 'min:1', 'max:255'],
            'color_rules' => ['nullable', 'array', 'max:20'],
            'color_rules.*.match' => ['required', 'string', 'max:100'],
            'color_rules.*.color' => ['required', 'string', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'year.required_without_all' => 'Choisissez une année ou une période.',
            'year.prohibits' => 'Choisissez soit une année, soit une période.',
            'year.between' => 'L\'année doit être comprise entre 2000 et 2100.',
            'from.required_with' => 'La date de début est obligatoire.',
            'to.required_with' => 'La date de fin est obligatoire.',
            'to.after_or_equal' => 'La date de fin doit être égale ou postérieure à la date de début.',
            'format.in' => 'Le format doit être CSV ou Excel.',
            'columns.*.in' => 'Une des colonnes demandées ne peut pas être exportée.',
            'extra_columns.max' => 'Vous ne pouvez pas ajouter plus de 20 colonnes.',
            'extra_columns.*.header.required' => 'Chaque colonne supplémentaire doit avoir un en-tête.',
            'color_rules.max' => 'Vous ne pouvez pas ajouter plus de 20 couleurs.',
            'color_rules.*.match.required' => 'Chaque couleur doit être liée à un titre.',
            'color_rules.*.color.regex' => 'Une des couleurs est invalide.',
        ];
    }

    /**
     * First and last day to export, both included.
     *
     * @return array{from: string, to: string}
     */
    public function period(): array
    {
        if ($this->filled('year')) {
            $year = $this->integer('year');

            return ['from' => "{$year}-01-01", 'to' => "{$year}-12-31"];
        }

        return ['from' => $this->string('from')->toString(), 'to' => $this->string('to')->toString()];
    }
}
