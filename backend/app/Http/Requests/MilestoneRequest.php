<?php

namespace App\Http\Requests;

use App\Domain\DomainError;
use Illuminate\Contracts\Validation\Validator;

/** 里程碑與封存操作的有界輸入。 */
class MilestoneRequest extends JsonOperationRequest
{
    /**
     * 依路由限制欄位, 所有修改要求原版本。
     *
     * @return array
     */
    public function rules(): array
    {
        $action = $this->route('milestoneAction');
        $base = ['requestId' => ['required', 'uuid'], ...($action === 'create' ? [] : ['expectedRevision' => ['required', 'integer:strict', 'min:1']])];

        return in_array($action, ['archive', 'restore', 'delete'], true) ? $base : [...$base, 'name' => ['required', 'string', 'max:80', 'not_regex:/^\s*$/u'], 'targetDate' => ['present', 'nullable', 'date_format:Y-m-d'], 'state' => ['required', 'in:active,completed']];
    }

    /**
     * 保留安全錯誤格式, 不回顯使用者輸入。
     *
     * @param  Validator  $validator  驗證結果
     * @return never
     */
    protected function failedValidation(Validator $validator): never
    {
        DomainError::fail('INVALID_INPUT', '請確認里程碑欄位與版本');
    }
}
