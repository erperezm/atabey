<?php

namespace App\Import;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

/**
 * Runs the data of a sheet row through the rules of the form request the API uses for the same
 * record (ATB-5.10), so an imported supplier, product or purchase obeys exactly the same rules as
 * one typed in the app, with no second copy of them.
 */
final class RequestValidator
{
    /**
     * @template T of FormRequest
     *
     * @param  class-string<T>  $request
     * @param  array<string, mixed>  $payload
     * @return array{data: array<string, mixed>, errors: list<string>}
     */
    public function validate(string $request, array $payload, mixed $user): array
    {
        $form = $request::create('/', 'POST', $payload);
        $form->setContainer(app())->setRedirector(app('redirect'));
        $form->setUserResolver(fn () => $user);

        try {
            $form->validateResolved();
        } catch (ValidationException $e) {
            $errors = [];
            foreach ($e->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $errors[] = $message;
                }
            }

            return ['data' => [], 'errors' => array_values(array_unique($errors))];
        }

        return ['data' => $form->validated(), 'errors' => []];
    }
}
