<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class FinishGameRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'result' => ['required', Rule::in(['white', 'black', 'draw'])],
            'reason' => ['nullable', 'string', 'max:64'],
            'started_at' => ['nullable', 'date'],
            'finished_at' => ['nullable', 'date'],

            'moves' => ['sometimes', 'array', 'list'],
            'moves.*' => [
                'required',
                'array:number,color,from,to,path,captured,promoted',
            ],

            'moves.*.number' => ['required', 'integer', 'min:1'],
            'moves.*.color' => ['required', Rule::in(['white', 'black'])],

            'moves.*.from' => ['required', 'array:row,col'],
            'moves.*.to' => ['required', 'array:row,col'],

            'moves.*.path' => ['required', 'array', 'list', 'min:2'],
            'moves.*.path.*' => ['required', 'array:row,col'],

            'moves.*.captured' => ['present', 'array', 'list'],
            'moves.*.captured.*' => ['required', 'array:row,col'],

            'moves.*.promoted' => ['required', 'boolean'],

            'moves.*.from.row' => ['required', 'integer', 'between:0,7'],
            'moves.*.from.col' => ['required', 'integer', 'between:0,7'],
            'moves.*.to.row' => ['required', 'integer', 'between:0,7'],
            'moves.*.to.col' => ['required', 'integer', 'between:0,7'],

            'moves.*.path.*.row' => ['required', 'integer', 'between:0,7'],
            'moves.*.path.*.col' => ['required', 'integer', 'between:0,7'],

            'moves.*.captured.*.row' => ['required', 'integer', 'between:0,7'],
            'moves.*.captured.*.col' => ['required', 'integer', 'between:0,7'],
        ];
    }

    /** @return array<int, \Closure> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                foreach ($this->input('moves', []) as $index => $move) {
                    $color = $index % 2 === 0 ? 'white' : 'black';

                    $path = $move['path'];
                    $first = $path[0];
                    $last = $path[count($path) - 1];

                    if (
                        (int) $move['number'] !== $index + 1 ||
                        $move['color'] !== $color
                    ) {
                        $validator->errors()->add(
                            "moves.$index",
                            'The moves must be complete and ordered, starting with white.',
                        );
                    }

                    if (
                        (int) $move['from']['row'] !== (int) $first['row'] ||
                        (int) $move['from']['col'] !== (int) $first['col'] ||
                        (int) $move['to']['row'] !== (int) $last['row'] ||
                        (int) $move['to']['col'] !== (int) $last['col']
                    ) {
                        $validator->errors()->add(
                            "moves.$index.path",
                            'The path must include its origin and destination.',
                        );
                    }

                    foreach (array_merge($path, $move['captured']) as $square) {
                        if (
                            ((int) $square['row'] + (int) $square['col']) % 2 !== 0
                        ) {
                            $validator->errors()->add(
                                "moves.$index",
                                'All squares must be playable squares.',
                            );
                        }
                    }
                }
            },
        ];
    }
}
