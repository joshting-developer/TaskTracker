<?php

namespace App\Http\Requests;

/** 驗證通知操作的輸入欄位。 */
class IssueWatchRequest extends InboxRequest
{
    /**
     * 依目前操作提供通知輸入驗證規則。
     *
     * @return array
     */
    public function rules(): array
    {
        return ['requestId' => ['required', 'uuid'], 'watching' => ['required', 'boolean:strict']];
    }
}
