<?php

namespace Subodh\SmartAiAssistant\Models;

use Illuminate\Database\Eloquent\Model;

class ErrorDefinition extends Model
{
    protected $table = 'smart_ai_error_definitions';

    protected $fillable = [
        'service',
        'key_text',
        'answer_en',
        'answer_hi',
        'meta',
        'created_by_ai',
    ];

    protected $casts = [
        'meta' => 'array',
        'created_by_ai' => 'boolean',
    ];

    /**
     * @return array<string, string> Every answer per language code, outdated translations included
     */
    public function allAnswers(): array
    {
        return array_filter(
            ['en' => $this->answer_en, 'hi' => $this->answer_hi] + (array) ($this->meta['answers'] ?? []),
            fn ($text) => is_string($text) && trim($text) !== '',
        );
    }

    /**
     * @return array<string, string> The answers users may see: without translations of an earlier master text
     */
    public function answers(): array
    {
        return array_diff_key($this->allAnswers(), array_flip((array) ($this->meta['outdated'] ?? [])));
    }
}
