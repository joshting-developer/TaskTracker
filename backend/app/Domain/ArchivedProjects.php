<?php

namespace App\Domain;

/** 純計算的封存寫入門檻, 共用於兩種專案授權入口。 */
class ArchivedProjects
{
    public const WRITES = ['issue.write', 'issue.delete', 'timeEntry.writeOwn', 'project.update', 'project.statuses.update', 'project.members.manage', 'project.tags.manage', 'board.manage'];

    /**
     * 指定寫入 permission 遇封存時統一拒絕, 讀權不變。
     *
     * @param  mixed  $archivedAt  封存時間
     * @param  string  $permission  指定操作權限
     * @return void
     */
    public static function authorize(mixed $archivedAt, string $permission): void
    {
        if ($archivedAt && in_array($permission, self::WRITES, true)) {
            self::reject();
        }
    }

    /**
     * 拒絕已封存專案的內容異動。
     *
     * @return never
     */
    public static function reject(): never
    {
        DomainError::fail('PROJECT_ARCHIVED', '專案已封存, 請先還原再修改');
    }
}
