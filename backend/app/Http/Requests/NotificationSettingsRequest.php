<?php

namespace App\Http\Requests;

use App\Domain\DomainError;
use App\Services\NotificationSettings;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** 驗證通知操作的輸入欄位。 */
class NotificationSettingsRequest extends FormRequest
{
    /**
     * 由既有交易邊界驗證操作者資格。
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * 依目前操作提供通知輸入驗證規則。
     *
     * @return array
     */
    public function rules(): array
    {
        $base = ['requestId' => ['required', 'uuid'], 'expectedRevision' => ['required', 'integer:strict', 'min:0']];
        if ($this->route('project')) {
            return [...$base, 'disabledKinds' => ['present', 'array', 'list', 'max:6'], 'disabledKinds.*' => ['string', 'distinct', Rule::in(NotificationSettings::KINDS)]];
        }

        return [...$base, 'host' => ['required', 'string', 'max:253', 'regex:/^[A-Za-z0-9.:-]+$/D'],
            'port' => ['required', 'integer:strict', 'min:1', 'max:65535'], 'encryption' => ['required', 'in:tls,ssl,none'],
            'username' => ['sometimes', 'nullable', 'string', 'max:255'], 'password' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'fromAddress' => ['required', 'email:rfc', 'max:255'], 'fromName' => ['sometimes', 'nullable', 'string', 'max:200', 'not_regex:/[\r\n]/'],
            'enabled' => ['sometimes', 'boolean:strict'], 'emailEvents' => ['sometimes', 'array', 'max:6'],
            'emailEvents.*' => ['string', 'distinct', Rule::in(NotificationSettings::KINDS)]];
    }

    /**
     * 將輸入驗證失敗轉成既有 API 錯誤格式。
     *
     * @param  Validator  $validator  validator
     * @return never
     */
    protected function failedValidation(Validator $validator): never
    {
        DomainError::fail('INVALID_INPUT', '請確認通知設定欄位');
    }
}
