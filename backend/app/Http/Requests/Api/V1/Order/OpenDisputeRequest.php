<?php

namespace App\Http\Requests\Api\V1\Order;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class OpenDisputeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->filled('reason_category') && $this->filled('reason')) {
            $this->merge([
                'reason_category' => $this->input('reason'),
            ]);
        }
    }

    public function rules(): array
    {
        $validateVideoExtension = static function (string $attribute, mixed $value, \Closure $fail): void {
            if (! $value instanceof UploadedFile) {
                return;
            }

            $ext = strtolower($value->getClientOriginalExtension());
            $mime = strtolower((string) $value->getMimeType());
            $allowedExtensions = ['mp4', 'mov', 'webm', 'm4v'];
            $isVideoMime = str_starts_with($mime, 'video/');

            if (! in_array($ext, $allowedExtensions, true) && ! $isVideoMime) {
                $fail('Video mở hàng phải có định dạng mp4, mov hoặc webm.');
            }
        };

        return [
            'reason_category' => ['required', 'string', 'max:50'],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'video' => ['nullable', 'file', 'max:51200', $validateVideoExtension],
            'evidence_video' => ['nullable', 'file', 'max:51200', $validateVideoExtension],
            'files' => ['nullable', 'array', 'max:6'],
            'files.*' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf,mp4,mov,webm', 'max:51200'],
            'images' => ['nullable', 'array', 'max:5'],
            'images.*' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'file_urls' => ['nullable', 'array', 'max:5'],
            'file_urls.*' => ['string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason_category.required' => 'Vui lòng chọn lý do khiếu nại.',
            'description.required' => 'Vui lòng nhập mô tả chi tiết lý do khiếu nại.',
            'description.min' => 'Mô tả chi tiết phải có ít nhất 10 ký tự.',
            'description.max' => 'Mô tả chi tiết không được vượt quá 2000 ký tự.',
            'video.file' => 'Video mở hàng không hợp lệ.',
            'video.max' => 'Video mở hàng không được vượt quá 50MB.',
            'evidence_video.file' => 'Video mở hàng không hợp lệ.',
            'evidence_video.max' => 'Video mở hàng không được vượt quá 50MB.',
            'files.*.mimes' => 'Tệp bằng chứng phải có định dạng jpg, jpeg, png, webp, pdf hoặc video mp4, mov, webm.',
            'files.*.max' => 'Mỗi tệp bằng chứng không được vượt quá 50MB.',
            'images.*.mimes' => 'Ảnh chụp lỗi phải có định dạng jpg, jpeg, png hoặc webp.',
            'images.*.max' => 'Mỗi ảnh chụp lỗi không được vượt quá 5MB.',
        ];
    }
}
