<?php

namespace App\Http\Requests\Api\V1\Order;

use Illuminate\Foundation\Http\FormRequest;

class SubmitDisputeEvidenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'message_note' => ['nullable', 'string', 'max:2000'],
            'note' => ['nullable', 'string', 'max:2000'],
            'description' => ['nullable', 'string', 'max:2000'],
            'file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf,mp4,mov,webm,m4v', 'max:51200'],
            'video' => ['nullable', 'file', 'mimes:mp4,mov,webm,m4v', 'max:51200'],
            'files' => ['nullable', 'array', 'max:8'],
            'files.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf,mp4,mov,webm,m4v', 'max:51200'],
            'images' => ['nullable', 'array', 'max:8'],
            'images.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'file_url' => ['nullable', 'string', 'max:500'],
            'file_urls' => ['nullable', 'array', 'max:8'],
            'file_urls.*' => ['string', 'max:500'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $hasNote = trim((string) ($this->input('message_note') ?? $this->input('note') ?? $this->input('description') ?? '')) !== '';
            $hasFile = $this->hasFile('file')
                || $this->hasFile('video')
                || $this->hasFile('files')
                || $this->hasFile('images')
                || trim((string) $this->input('file_url', '')) !== ''
                || ! empty($this->input('file_urls', []));

            if (! $hasNote && ! $hasFile) {
                $validator->errors()->add('message_note', 'Vui lòng nhập ghi chú giải trình hoặc tải lên ảnh/video bằng chứng.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'message_note.max' => 'Ghi chú không được vượt quá 2000 ký tự.',
            'note.max' => 'Ghi chú không được vượt quá 2000 ký tự.',
            'file.mimes' => 'Tệp bằng chứng phải có định dạng ảnh, PDF hoặc video (mp4, mov, webm).',
            'file.max' => 'Tệp bằng chứng không được vượt quá 50MB.',
            'video.mimes' => 'Video bằng chứng phải có định dạng mp4, mov, webm hoặc m4v.',
            'video.max' => 'Video bằng chứng không được vượt quá 50MB.',
        ];
    }
}
