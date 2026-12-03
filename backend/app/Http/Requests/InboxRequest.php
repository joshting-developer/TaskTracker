<?php

namespace App\Http\Requests;

use App\Domain\DomainError;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/** 驗證收件匣查詢與已讀更新輸入。 */
class InboxRequest extends FormRequest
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
        if ($this->isMethod('GET')) {
            return ['tab' => ['sometimes', 'in:all,issues,todos'], 'unread' => ['sometimes', 'in:0,1'],
                'page' => ['sometimes', 'integer', 'min:1', 'max:501'], 'perPage' => ['sometimes', 'integer', 'min:1', 'max:50'],
                'search' => ['sometimes', 'string', 'max:100']];
        }
        $idsRule = $this->is('api/v1/inbox/read-all') ? 'prohibited' : ($this->is('api/v1/inbox/read') ? 'required' : 'required_without:before');
        $beforeRule = $this->is('api/v1/inbox/read') ? 'prohibited' : ($this->is('api/v1/inbox/read-all') ? 'required' : 'required_without:ids');

        return ['requestId' => ['required', 'uuid'], 'tab' => ['sometimes', 'in:all,issues,todos'],
            'ids' => [$idsRule, 'prohibits:before', 'array', 'min:1', 'max:100'],
            'ids.*' => ['string', 'max:200', 'distinct'], 'before' => [$beforeRule, 'date'],
            'watching' => ['sometimes', 'boolean:strict']];
    }

    /**
     * 將輸入驗證失敗轉成既有 API 錯誤格式。
     *
     * @param  Validator  $validator  validator
     * @return never
     */
    protected function failedValidation(Validator $validator): never
    {
        DomainError::fail('INVALID_INPUT', '請確認收件匣查詢或已讀範圍');
    }
}
