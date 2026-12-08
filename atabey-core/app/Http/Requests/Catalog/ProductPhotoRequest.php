<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;

/** The photo of a product (ATB-3.5): a real picture of a sensible size. */
class ProductPhotoRequest extends FormRequest
{
    /** The largest upload, in kilobytes. It is shrunk to 400 px right after. */
    private const MAX_KB = 5120;

    public function authorize(): bool
    {
        return true; // The route's `can:products.update` middleware decides who may.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // `image` also checks the content, not only the extension. The pixel limit keeps
            // GD from running out of memory on a huge picture.
            'photo' => [
                'required', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:'.self::MAX_KB,
                'dimensions:max_width=6000,max_height=6000',
            ],
        ];
    }
}
