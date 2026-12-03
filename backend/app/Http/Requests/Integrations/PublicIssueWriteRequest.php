<?php

namespace App\Http\Requests\Integrations;

use App\Domain\DomainError;
use App\Http\Requests\JsonOperationRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

/** 公開Issue輸入allowlist，路徑資源／操作者不取自payload，PATCH保留省略欄位。 */
class PublicIssueWriteRequest extends JsonOperationRequest
{
    /**
     * 驗證前先確認輸入是JSON物件且大小在上限內。
     *
     * @return void 只驗JSON物件／大小，保留省略語意。
     */
    protected function prepareForValidation(): void
    {
        $this->replace($this->payload());
    }

    /**
     * 公開卡片寫入的HTTP欄位驗證規則。
     *
     * @return array HTTP欄位與限制；跨資源規則交既有業務Service。
     */
    public function rules(): array
    {
        $base = ['requestId' => ['required', 'uuid']];
        if ($this->routeIs('public.issues.comment')) {
            return [...$base, 'expectedRevision' => ['required', 'integer:strict', 'min:1'], 'content' => ['required', 'string', 'max:2000']];
        }
        if ($this->routeIs('public.issues.delete')) {
            return [...$base, 'expectedRevision' => ['required', 'integer:strict', 'min:1']];
        }
        $create = $this->routeIs('public.issues.create');

        return [...$base, ...($create ? [] : ['expectedRevision' => ['required', 'integer:strict', 'min:1']]), ...self::issueFields($create), 'boardIds' => $create ? ['sometimes', 'array', 'list', 'max:20'] : ['prohibited'], 'boardIds.*' => ['required', 'string', 'max:100', 'distinct']];
    }

    /**
     * 公開卡片欄位allowlist，單筆與批次共用避免規則分歧。
     *
     * @param  bool  $create  建立時title必填
     * @param  string  $prefix  批次項目前綴，例如`items.*.`
     * @return array<string,array<int,mixed>> 欄位規則
     */
    public static function issueFields(bool $create, string $prefix = ''): array
    {
        $rules = [
            'title' => [$create ? 'required' : 'sometimes', 'string', 'min:1', 'max:180'],
            'description' => ['sometimes', 'string', 'max:6000'],
            'state' => ['sometimes', 'string', 'max:100'],
            'priority' => ['sometimes', Rule::in(['urgent', 'high', 'normal', 'low'])],
            'type' => ['sometimes', Rule::in(['epic', 'task', 'bug'])],
            'assignee' => ['sometimes', 'string', 'max:60'],
            'startDate' => ['sometimes', 'nullable', 'string', 'max:10'],
            'endDate' => ['sometimes', 'nullable', 'string', 'max:10'],
            'dueDate' => ['sometimes', 'string', 'max:10'],
            'milestoneId' => ['sometimes', 'string', 'max:100'],
            'epicId' => ['sometimes', 'string', 'max:100'],
            'parentIssueId' => ['sometimes', 'string', 'max:100'],
            'relatedIssueIds' => ['sometimes', 'array', 'max:200'],
            'relatedIssueIds.*' => ['string', 'max:100', 'distinct'],
            'estimateMinutes' => ['sometimes', 'integer:strict', 'min:0', 'max:525600'],
        ];

        return collect($rules)->mapWithKeys(fn ($rule, $field) => [$prefix.$field => $rule])->all();
    }

    /**
     * 避免輸出驗證欄位原文，維持400 error envelope。
     *
     * @param  Validator  $validator  Laravel驗證結果
     * @return never 拒絕非法輸入
     */
    protected function failedValidation(Validator $validator): never
    {
        DomainError::fail('INVALID_INPUT', '請確認任務欄位、expectedRevision與requestId');
    }
}
