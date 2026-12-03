<script setup>
import { displayTimeZone, locale, t } from '../i18n/index.js';
import { computed, onScopeDispose, ref, shallowRef, watch } from 'vue';
import { api } from '../api/index.js';
import { usePolling } from '../composables/usePolling.js';
import { pollIntervals } from '../ui/pollingConfig.js';
const props = defineProps({ project: Object, permissions: Array });
const emit = defineEmits(['open', 'access']);
const result = shallowRef(null), page = ref(1), loading = ref(false);
const status = shallowRef(null), message = ref(''), error = ref(''), busy = ref(false);
const expanded = shallowRef(null), bodyLoading = ref(false);
const entries = computed(() => result.value?.items || []);
let generation = 0, controller, bodyController, disposed = false;

function accessFailure(failure) {
  if (['NOT_FOUND', 'FORBIDDEN', 'WORKSPACE_CHANGED', 'UNAUTHENTICATED'].includes(failure.code)) {
    result.value = null;
    expanded.value = null;
    emit('access');
  }
}
async function refresh() {
  const current = ++generation;
  controller?.abort();
  bodyController?.abort();
  if (bodyLoading.value) expanded.value = null;
  bodyLoading.value = false;
  controller = new AbortController();
  loading.value = true;
  error.value = '';
  try {
    const data = await api.projectNotifications(props.project.id, { page: page.value, perPage: 20 }, { signal: controller.signal });
    if (current !== generation) return;
    result.value = data;
    if (expanded.value && !data.items.some(item => item.id === expanded.value.id)) expanded.value = null;
    poller.report(null);
    if (page.value > data.lastPage) page.value = data.lastPage;
  } catch (failure) {
    if (current !== generation || ['ABORTED', 'STALE_RESPONSE'].includes(failure.code)) return;
    poller.report(failure);
    error.value = failure.message;
    accessFailure(failure);
  } finally {
    if (current === generation) loading.value = false;
  }
}
async function openBody(entry) {
  bodyController?.abort();
  if (expanded.value?.id === entry.id) { expanded.value = null; bodyLoading.value = false; return; }
  const request = new AbortController();
  bodyController = request;
  expanded.value = { id: entry.id };
  bodyLoading.value = true;
  error.value = '';
  try {
    const data = await api.projectNotification(props.project.id, entry.id, { signal: request.signal });
    if (!request.signal.aborted && !disposed) expanded.value = data;
  } catch (failure) {
    if (!request.signal.aborted && !disposed) { error.value = failure.message; accessFailure(failure); }
  } finally {
    if (bodyController === request) bodyLoading.value = false;
  }
}
function timestamp(value) {
  return new Intl.DateTimeFormat(locale.value, { timeZone: displayTimeZone.value, month: 'numeric', day: 'numeric', hour: '2-digit', minute: '2-digit' }).format(new Date(value));
}
// 背景更新交由共用輪詢生命週期；隱藏／離線時只中止請求，讓finally收回loading。
const poller = usePolling({
  task: refresh,
  interval: pollIntervals.notifications,
  onPause: () => { controller?.abort(); bodyController?.abort(); },
});
watch(() => props.project.id, () => { result.value = null; page.value = 1; status.value = null; refresh(); }, { immediate: true });
watch(page, refresh);
poller.start();
onScopeDispose(() => { disposed = true; generation++; controller?.abort(); bodyController?.abort(); });
defineExpose({ refresh });
</script>
<template>
  <section class="notification-workspace" :aria-label="t('專案通知紀錄')">
    <header class="section-title"><h2>{{ t('專案通知紀錄') }}</h2><button class="button secondary" :disabled="loading" @click="refresh">{{ t('重新整理') }}</button></header>
    <div v-if="message" class="success-box" role="status">{{ message }}</div>
    <div v-if="error" class="error-box" role="alert">{{ t(error) }}</div>
    <p v-if="loading" role="status">{{ t('載入通知中…') }}</p>
    <div v-if="result && !entries.length" class="empty-state"><h2>{{ t('目前還沒有通知') }}</h2></div>
    <!-- TT-314：改成「已關閉」「待驗收」的狀態通知要一眼看出來 -->
    <article v-for="entry in entries" :key="entry.id" class="notification-card" :class="{ important: entry.kind === 'status_important' }">
      <header><strong>{{ entry.subject }}</strong><span class="notification-tags"><span v-if="entry.kind === 'status_important'" class="important-tag">{{ t('重要狀態') }}</span><span class="type-tag">{{ t(({preview:'僅站內',in_app:'僅站內',queued:'等候寄信',sending:'寄送中',sent:'已寄出',failed:'寄送失敗',skipped:'已略過'})[entry.status] || entry.status) }}</span></span></header>
      <div class="notification-meta"><span>{{ t('收件人') }} {{ entry.email }}</span><time>{{ timestamp(entry.createdAt) }}</time></div>
      <button class="text-button" :aria-expanded="expanded?.id === entry.id" @click="openBody(entry)">{{ expanded?.id === entry.id ? t('收起內容') : t('查看內容') }}</button>
      <div v-if="expanded?.id === entry.id"><p v-if="bodyLoading" role="status">{{ t('載入內容中…') }}</p><p v-else>{{ expanded.body }}</p></div>
      <button class="text-button" @click="emit('open', { id: entry.issueId, projectId: project.id }, true)">{{ entry.identifier }} →</button>
    </article>
    <div v-if="result?.lastPage > 1" class="pagination" :aria-label="t('通知預覽分頁')"><button class="text-button" :disabled="loading || page <= 1" @click="page--">{{ t('上一頁') }}</button><span>{{ page }} / {{ result.lastPage }}</span><button class="text-button" :disabled="loading || page >= result.lastPage" @click="page++">{{ t('下一頁') }}</button></div>
  </section>
</template>
