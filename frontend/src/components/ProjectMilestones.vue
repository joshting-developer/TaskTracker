<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { api } from '../api/index.js';
import { t } from '../i18n/index.js';
const props = defineProps({ project: { type: Object, required: true }, readOnly: Boolean });
const emit = defineEmits(['updated']);
const items = ref([]), error = ref(''), busy = ref(false), loaded = ref(false), baseline = ref('');
const form = reactive({ id: '', name: '', targetDate: '', state: 'active', revision: 0 });
let pending, archivePending, generation = 0;
const canEdit = computed(() => !props.readOnly && !props.project.archivedAt && props.project.permissions?.includes('project.update'));
const dirty = computed(() => JSON.stringify(form) !== baseline.value);
defineExpose({ dirty, saving: busy });
function reset() { Object.assign(form, { id: '', name: '', targetDate: '', state: 'active', revision: 0 }); baseline.value = JSON.stringify(form); pending = null; }
async function load() { const current = ++generation; loaded.value = false; try { const result = await api.milestones(props.project.id, { perPage: 100 }); if (current === generation) { items.value = result.items; loaded.value = true; } } catch (failure) { if (current === generation) error.value = failure.message; } }
watch(() => props.project.id, () => { reset(); error.value = ''; load(); }, { immediate: true });
function edit(item) { if (dirty.value && !window.confirm(t('還有未儲存的內容, 確定要切換任務嗎？'))) return; Object.assign(form, item); baseline.value = JSON.stringify(form); pending = null; }
function fresh() { if (!dirty.value || window.confirm(t('還有未儲存的內容, 確定要關閉嗎？'))) reset(); }
async function save(remove = false) {
  if (busy.value || !canEdit.value) return;
  if (remove && !window.confirm(t('確定刪除此里程碑？'))) return;
  const payload = remove ? { expectedRevision: form.revision } : { name: form.name, targetDate: form.targetDate || null, state: form.state, ...(form.id ? { expectedRevision: form.revision } : {}) };
  const signature = JSON.stringify([form.id, remove, payload]);
  if (pending?.signature !== signature) pending = { signature, requestId: crypto.randomUUID() };
  busy.value = true; error.value = '';
  try { const result = await api[remove ? 'deleteMilestone' : 'saveMilestone'](props.project.id, form.id, { ...payload, requestId: pending.requestId }); if (remove) reset(); else { form.id = result.id; form.revision = result.revision; baseline.value = JSON.stringify(form); pending = null; } await load(); emit('updated'); }
  catch (failure) { error.value = failure.message; } finally { busy.value = false; }
}
async function archive() {
  if (busy.value || dirty.value) return;
  if (!window.confirm(t(props.project.archivedAt ? '確定還原此專案？' : '封存後專案只能讀取, 確定繼續？'))) return;
  const signature = JSON.stringify([props.project.id, props.project.revision, Boolean(props.project.archivedAt)]);
  if (archivePending?.signature !== signature) archivePending = { signature, requestId: crypto.randomUUID() };
  busy.value = true; error.value = '';
  try { await api.archiveProject(props.project.id, Boolean(props.project.archivedAt), { expectedRevision: props.project.revision, requestId: archivePending.requestId }); archivePending = null; emit('updated', t('專案狀態已更新')); }
  catch (failure) { error.value = failure.message; } finally { busy.value = false; }
}
</script>
<template>
<section class="settings-workspace" :aria-label="t('里程碑')">
  <header class="section-title"><h2>{{ t('里程碑') }}</h2><button v-if="!readOnly && project.canArchive" type="button" class="button secondary" :disabled="busy || dirty" @click="archive">{{ t(project.archivedAt ? '還原專案' : '封存專案') }}</button></header>
  <p v-if="project.archivedAt" role="status">{{ t('專案已封存, 請先還原再修改') }}</p>
  <p v-if="error" role="alert" class="error-box">{{ t(error) }} <button type="button" class="text-button" :disabled="busy" @click="load">{{ t('重試') }}</button></p>
  <p v-if="!loaded && !error" role="status">{{ t('載入中…') }}</p><p v-if="loaded && !items.length" class="subtle">{{ t('尚無里程碑') }}</p>
  <ul><li v-for="item in items" :key="item.id"><button v-if="canEdit" type="button" class="text-button" :disabled="busy" @click="edit(item)">{{ item.name }}</button><span v-else>{{ item.name }}</span> · {{ item.targetDate || t('未設定') }} · {{ t(item.state === 'completed' ? '已完成' : '進行中') }} · {{ item.closed }}/{{ item.total }} ({{ item.progress }}%)</li></ul>
  <form v-if="canEdit" @submit.prevent="save(false)"><fieldset :disabled="busy || !loaded"><button type="button" class="text-button" @click="fresh">{{ t('新增里程碑') }}</button><label class="field">{{ t('名稱') }}<input v-model="form.name" required maxlength="80" /></label><label class="field">{{ t('目標日') }}<input v-model="form.targetDate" type="date" /></label><label class="field">{{ t('狀態') }}<select v-model="form.state"><option value="active">{{ t('進行中') }}</option><option value="completed">{{ t('已完成') }}</option></select></label><footer class="settings-footer"><button class="button primary" :disabled="!dirty">{{ t('儲存里程碑') }}</button><button v-if="form.id" type="button" class="text-button" @click="save(true)">{{ t('刪除里程碑') }}</button></footer></fieldset></form>
</section>
</template>
