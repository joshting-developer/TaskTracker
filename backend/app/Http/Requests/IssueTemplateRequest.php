<?php

namespace App\Http\Requests;

use App\Domain\DomainError;
use Illuminate\Contracts\Validation\Validator;

/** 限制範本設定及套用建卡的輸入大小與欄位。 */
class IssueTemplateRequest extends JsonOperationRequest
{
    /**
     * 全域中介層會把空字串轉成 null；標題前綴與描述允許留空, 轉回空字串再驗證。
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        foreach (['titlePrefix', 'description'] as $field) {
            if ($this->exists($field) && $this->input($field) === null) {
                $this->merge([$field => '']);
            }
        }
    }

    /**
     * 依伺服器路由決定可寫欄位。
     *
     * @return array
     */
    public function rules(): array
    {
        $base = ['requestId' => ['required', 'uuid']];
        if ($this->route('templateAction') !== 'create') {
            $base['expectedRevision'] = ['required', 'integer:strict', 'min:1'];
        }
        if ($this->route('templateAction') === 'delete') {
            return $base;
        }
        if ($this->route('templateAction') === 'apply') {
            return [...$base, 'issue' => ['required', 'array'], 'tagIds' => ['present', 'array', 'list', 'max:20'], 'tagIds.*' => ['uuid', 'distinct']];
        }

        return [...$base, 'name' => ['required', 'string', 'max:80', 'not_regex:/^\s*$/u'], 'type' => ['required', 'in:task,bug,epic'], 'titlePrefix' => ['present', 'string', 'max:100'], 'description' => ['present', 'string', 'max:6000', 'not_regex:/attachment:/i'], 'priority' => ['required', 'in:low,normal,high,urgent'], 'tagIds' => ['present', 'array', 'list', 'max:20'], 'tagIds.*' => ['uuid', 'distinct']];
    }

    /**
     * 不回顯輸入內容的驗證錯誤。
     *
     * @param  Validator  $validator  輸入驗證結果
     * @return never
     */
    protected function failedValidation(Validator $validator): never
    {
        DomainError::fail('INVALID_INPUT', '請確認範本欄位與版本');
    }
}
