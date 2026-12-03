<?php

use App\Http\Controllers\Integrations\ApiSpecificationController;
use App\Http\Controllers\Integrations\DeveloperDocumentationController;
use App\Http\Controllers\Integrations\PersonalTokensController;
use App\Http\Controllers\Integrations\PublicAttachmentsController;
use App\Http\Controllers\Integrations\PublicBoardsController;
use App\Http\Controllers\Integrations\PublicInboxController;
use App\Http\Controllers\Integrations\PublicIssueChangesController;
use App\Http\Controllers\Integrations\PublicIssueExternalController;
use App\Http\Controllers\Integrations\PublicIssuesController;
use App\Http\Controllers\Integrations\PublicNotificationsController;
use App\Http\Controllers\Integrations\PublicProjectsController;
use App\Http\Controllers\Integrations\PublicQueriesController;
use App\Http\Controllers\Integrations\PublicTagsController;
use App\Http\Controllers\Integrations\PublicTimeEntriesController;
use App\Http\Controllers\Integrations\PublicTodosController;
use App\Http\Controllers\Integrations\TokenIdentityController;
use App\Http\Controllers\ProjectMilestonesController;
use App\Http\Middleware\RecordHttpOperation;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::get('/api/v1/personal-token-audits', [PersonalTokensController::class, 'audits'])->name('v1.personal-token-audits')->block(10, 10);
Route::get('/api/v1/personal-tokens', [PersonalTokensController::class, 'index'])->name('v1.personal-tokens')->block(10, 10);
Route::post('/api/v1/personal-tokens', [PersonalTokensController::class, 'store'])->name('v1.personal-tokens.store')->middleware('throttle:personal-token-create')->block(10, 10);
Route::post('/api/v1/personal-tokens/{token}/revoke', [PersonalTokensController::class, 'revoke'])->name('v1.personal-tokens.revoke')->middleware('throttle:personal-token-revoke')->block(10, 10);
Route::get('/api/public/v1/me', [TokenIdentityController::class, 'show'])->name('public.v1.me')->middleware('throttle:public-api-v1')->withoutMiddleware([
    StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class,
]);
Route::get('/api/public/openapi.json', [ApiSpecificationController::class, 'show'])->name('public.openapi')->withoutMiddleware([
    StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class,
]);

Route::get('/api/public/contract.md', [ApiSpecificationController::class, 'contract'])->name('public.contract')->withoutMiddleware([
    StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class,
]);

Route::prefix('/api/public/v1')->middleware('throttle:public-api-v1')->withoutMiddleware([
    StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class,
])->group(function () {
    $queries = PublicQueriesController::class;
    $projects = PublicProjectsController::class;
    Route::get('/projects', [$projects, 'projects'])->name('public.v1.projects');
    Route::get('/projects/{project}', [$projects, 'project'])->name('public.v1.projects.show');
    Route::get('/projects/{project}/members', [$projects, 'members'])->name('public.v1.projects.members');
    Route::get('/projects/{project}/milestones', [ProjectMilestonesController::class, 'publicIndex'])->name('public.v1.projects.milestones');
    Route::get('/projects/{project}/statuses', [$projects, 'statuses'])->name('public.v1.projects.statuses');
    Route::get('/projects/{project}/issues', [$queries, 'issues'])->name('public.v1.projects.issues');
    Route::get('/projects/{project}/issue-changes', [PublicIssueChangesController::class, 'changes'])->name('public.v1.projects.issue-changes');
    Route::get('/projects/{project}/issue-deletions', [PublicIssueChangesController::class, 'deletions'])->name('public.v1.projects.issue-deletions');
    Route::get('/projects/{project}/issues/{issue}', [$queries, 'issue'])->name('public.v1.projects.issues.show');
    Route::get('/projects/{project}/issues/{issue}/comments', [$queries, 'comments'])->name('public.v1.projects.issues.comments');
    Route::get('/projects/{project}/issues/external/{source}/{externalId}', [PublicIssueExternalController::class, 'show'])->name('public.v1.projects.issues.external.show');
});

Route::prefix('/api/public/v1/projects/{project}/issues')->middleware('throttle:public-api-v1')->withoutMiddleware([
    StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class,
])->group(function () {
    $writes = PublicIssuesController::class;
    Route::post('/', [$writes, 'execute'])->name('public.issues.create');
    Route::patch('/{issue}', [$writes, 'execute'])->name('public.issues.update');
    Route::post('/{issue}/comments', [$writes, 'execute'])->name('public.issues.comment');
    Route::delete('/{issue}', [$writes, 'execute'])->name('public.issues.delete');
    Route::put('/external/{source}/{externalId}', [PublicIssueExternalController::class, 'upsert'])->name('public.issues.upsert');
    Route::post('/external-batch', [PublicIssueExternalController::class, 'batch'])->name('public.issues.batch');
});

// Attachment metadata and bytes remain private even with a public API route.
Route::prefix('/api/public/v1/projects/{project}')->middleware('throttle:public-api-v1')->withoutMiddleware([
    StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class,
])->group(function () {
    $attachments = PublicAttachmentsController::class;
    Route::get('/attachments/limits', [$attachments, 'limits'])->name('public.v1.attachments.limits');
    Route::post('/attachments', [$attachments, 'upload'])->middleware('throttle:30,1')->name('public.attachments.upload');
    Route::get('/attachments/{attachment}', [$attachments, 'show'])->name('public.v1.attachments.show');
    Route::get('/attachments/{attachment}/content', [$attachments, 'content'])->name('public.v1.attachments.content');
    Route::get('/issues/{issue}/attachments', [$attachments, 'index'])->name('public.v1.attachments.index');
    Route::post('/attachments/{attachment}/bind', [$attachments, 'bind'])->name('public.attachments.bind');
});

// TT-311：小待辦是工作空間層級, 不在Project底下。
Route::prefix('/api/public/v1')->middleware('throttle:public-api-v1')->withoutMiddleware([
    StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class,
])->group(function () {
    $todos = PublicTodosController::class;
    Route::get('/todos', [$todos, 'index'])->name('public.v1.todos');
    Route::get('/todos/{todo}/comments', [$todos, 'events'])->defaults('kind', 'comments')->name('public.v1.todos.comments');
    Route::get('/todos/{todo}/handoffs', [$todos, 'events'])->defaults('kind', 'handoffs')->name('public.v1.todos.handoffs');
    Route::get('/todos/{todo}', [$todos, 'show'])->name('public.v1.todos.show');
    Route::get('/todo-assignees', [$todos, 'assignees'])->name('public.v1.todo-assignees');
    Route::post('/todos', [$todos, 'execute'])->name('public.todos.create');
    Route::patch('/todos/{todo}', [$todos, 'execute'])->name('public.todos.update');
    Route::post('/todos/{todo}/comments', [$todos, 'execute'])->name('public.todos.comment');
    Route::post('/todos/{todo}/forward', [$todos, 'execute'])->name('public.todos.forward');
    Route::post('/todos/{todo}/complete', [$todos, 'execute'])->name('public.todos.complete');
    Route::post('/todos/{todo}/reopen', [$todos, 'execute'])->name('public.todos.reopen');
    Route::post('/todos/{todo}/return', [$todos, 'execute'])->name('public.todos.return');
    // TT-315：我的通知（寄給Token本人的任務通知）, 也是工作空間層級。
    Route::post('/notifications/read', [PublicInboxController::class, 'read'])->name('public.v1.notifications.read');
    Route::get('/projects/{project}/issues/{issue}/watch', [PublicInboxController::class, 'watch'])->name('public.v1.issue.watch');
    Route::put('/projects/{project}/issues/{issue}/watch', [PublicInboxController::class, 'setWatch'])->name('public.v1.issue.watch.set');
    Route::get('/notifications', [PublicNotificationsController::class, 'index'])->name('public.v1.notifications');
});

Route::prefix('/api/public/docs')->withoutMiddleware([
    StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class,
])->group(function () {
    $docs = DeveloperDocumentationController::class;
    Route::get('/assets/styles.css', [$docs, 'styles'])->name('public.docs.styles');
    Route::get('/examples.{language}', [$docs, 'example'])->where('language', 'py|sh')->name('public.docs.example');
    Route::get('/{page?}', [$docs, 'show'])->name('public.docs.page');
});

Route::prefix('/api/public/v1/projects/{project}/boards')->middleware('throttle:public-api-v1')->withoutMiddleware([
    StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class,
])->group(function () {
    Route::get('/', [PublicBoardsController::class, 'index'])->name('public.v1.boards');
    Route::post('/preview', [PublicBoardsController::class, 'preview'])->name('public.v1.boards.preview');
    Route::post('/', [PublicBoardsController::class, 'write'])->name('public.boards.create');
    Route::patch('/{board}', [PublicBoardsController::class, 'write'])->name('public.boards.update');
    Route::get('/{board}', [PublicBoardsController::class, 'show'])->name('public.v1.boards.show');
    Route::get('/{board}/issues', [PublicBoardsController::class, 'issues'])->name('public.v1.boards.issues');
});

Route::prefix('/api/public/v1/projects/{project}')->middleware(['throttle:public-api-v1', RecordHttpOperation::class])->withoutMiddleware([
    StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class,
])->group(function () {
    $tags = PublicTagsController::class;
    Route::get('/tags', [$tags, 'index'])->name('public.v1.tags.index');
    Route::get('/tags/{tag}', [$tags, 'show'])->name('public.v1.tags.show');
    Route::post('/tags', [$tags, 'write'])->defaults('tagAction', 'create')->name('public.tags.create');
    Route::patch('/tags/{tag}', [$tags, 'write'])->defaults('tagAction', 'update')->name('public.tags.update');
    Route::delete('/tags/{tag}', [$tags, 'write'])->defaults('tagAction', 'delete')->name('public.tags.delete');
    Route::patch('/issues/{issue}/tags', [$tags, 'write'])->defaults('tagAction', 'apply')->name('public.tags.apply');
});

// 本人工時與單卡可見工時, 不提供工作空間無界匯出。
Route::prefix('/api/public/v1/projects/{project}')->middleware(['throttle:public-api-v1', RecordHttpOperation::class])->withoutMiddleware([
    StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class,
])->group(function () {
    $time = PublicTimeEntriesController::class;
    Route::get('/time-entries', [$time, 'index'])->name('public.time.index');
    Route::get('/issues/{issue}/time-entries', [$time, 'issue'])->name('public.time.issue');
    Route::post('/time-entries', [$time, 'write'])->name('public.time.create');
    Route::patch('/time-entries/{entry}', [$time, 'write'])->name('public.time.update');
    Route::post('/time-entries/{entry}/void', [$time, 'write'])->name('public.time.void');
});
