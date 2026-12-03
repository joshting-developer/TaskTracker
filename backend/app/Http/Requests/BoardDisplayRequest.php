<?php

namespace App\Http\Requests;

use App\Domain\DomainError;
use Illuminate\Contracts\Validation\Validator;

/** 看板顯示的有界寫入輸入。 */
class BoardDisplayRequest extends JsonOperationRequest
{
    /**
     * 限制分組模式、WIP 上限與正式版本。
     *
     * @return array
     */
    public function rules(): array
    {
        return ['requestId' => ['required', 'uuid'], 'expectedRevision' => ['required', 'integer:strict', 'min:0'], 'group' => ['required', 'in:type,epic,none,assignee'], 'wipLimit' => ['required', 'integer:strict', 'min:0', 'max:500']];
    }

    /**
     * 保留固定錯誤格式且不回顯輸入。
     *
     * @param  Validator  $validator  輸入驗證結果
     * @return never
     */
    protected function failedValidation(Validator $validator): never
    {
        DomainError::fail('INVALID_INPUT', '請確認看板分組與 WIP 上限');
    }
}
