<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { api } from '../api/index.js';
import { t } from '../i18n/index.js';
import { TYPES, PRIORITIES } from '../domain/model.js';
import MarkdownEditor from './MarkdownEditor.vue';
import PagedSelect from './PagedSelect.vue';
const props = defineProps({ projectId: { type: String, required: true } });
const items = ref([]), selected = ref(''), busy = ref(false), error = ref(''), loaded = ref(false), baseline = ref('');
const form = reactive({});
const tagChoice = ref(''), tagNames = ref({});
let pending = null, generation = 0;
function chooseTag(item) { if (!form.tagIds.includes(item.id) && form.tagIds.length < 20) form.tagIds.push(item.id); tagNames.value[item.id] = item.name; tagChoice.value = ''; }
const dirty = computed(() => JSON.stringify(form) !== baseline.value);
defineExpose({ dirty, saving: busy });
function reset() { Object.assign(form, { name: '', type: 'task', titlePrefix: '', description: '', priority: 'normal', tagIds: [], revision: 0 }); selected.value = ''; baseline.value = JSON.stringify(form); pending = null; }
async function load() { const current = ++generation; loaded.value = false; error.value = ''; try { const result = await api.templates(props.projectId); if (current === generation) { items.value = result.items; loaded.value = true; } } catch (failure) { if (current === generation) error.value = failure.message; } }
watch(() => props.projectId, () => { reset(); load(); }, { immediate: true });
async function edit(id) {
  const scope = props.projectId, current = generation;
  if (dirty.value && !window.confirm(t('套用範本將覆蓋目前欄位, 確定繼續？'))) return;
  busy.value = true; error.value = '';
  try { const item = await api.template(scope, id); if (current !== generation) return; Object.assign(form, item); await Promise.all(form.tagIds.map(async tag => { try { tagNames.value[tag] = (await api.tag(props.projectId, tag)).name; } catch { tagNames.value[tag] = t('標籤已移除'); } })); selected.value = id; baseline.value = JSON.stringify(form); pending = null; }
  catch (failure) { error.value = failure.message; } finally { busy.value = false; }
}
function newTemplate() { if (!dirty.value || window.confirm(t('套用範本將覆蓋目前欄位, 確定繼續？'))) reset(); }
async function save(remove = false) {
  if (busy.value || !loaded.value) return;
  if (remove && !window.confirm(t('確定刪除此範本？已建立的任務不受影響。'))) return;
  const input = remove ? { expectedRevision: form.revision } : { name: form.name, type: form.type, titlePrefix: form.titlePrefix, description: form.description, priority: form.priority, tagIds: form.tagIds, ...(selected.value ? { expectedRevision: form.revision } : {}) };
  const signature = JSON.stringify([selected.value, remove, input]);
  if (pending?.signature !== signature) pending = { signature, requestId: crypto.randomUUID() };
  busy.value = true; error.value = '';
  try { const result = await api[remove ? 'deleteTemplate' : 'saveTemplate'](props.projectId, selected.value, { ...input, requestId: pending.requestId }); pending = null; if (remove) reset(); else { selected.value = result.id; form.revision = result.revision; baseline.value = JSON.stringify(form); } await load(); }
  catch (failure) { error.value = failure.message; } finally { busy.value = false; }
}
function tags(filters, options) { return api.tags(props.projectId, filters, options); }
</script>
<template>
<section class="settings-workspace" :aria-label="t('任務範本')">
  <header class="section-title"><h2>{{ t('任務範本') }}</h2></header>
  <p class="subtle">{{ t('範本僅供此專案使用, 修改不影響已建立的任務。') }}</p>
  <p v-if="error" class="error-box" role="alert">{{ t(error) }} <button v-if="!loaded" type="button" class="text-button" :disabled="busy" @click="load">{{ t('重試') }}</button></p>
  <p v-if="!loaded && !error" role="status">{{ t('載入中…') }}</p>
  <p v-if="loaded && !items.length" class="subtle">{{ t('尚無任務範本') }}</p>
  <ul><li v-for="item in items" :key="item.id"><button type="button" class="text-button" :disabled="busy" @click="edit(item.id)">{{ item.name }}</button></li></ul>
  <button type="button" class="button secondary" :disabled="busy || !loaded" @click="newTemplate">{{ t('新增範本') }}</button>
  <form @submit.prevent="save(false)"><fieldset :disabled="busy || !loaded">
    <label class="field">{{ t('範本名稱') }}<input v-model="form.name" required maxlength="80" /></label>
    <label class="field">{{ t('標題前綴') }}<input v-model="form.titlePrefix" maxlength="100" /></label>
    <label class="field">{{ t('類型') }}<select v-model="form.type"><option v-for="item in TYPES" :key="item.id" :value="item.id">{{ t(item.label) }}</option></select></label>
    <label class="field">{{ t('優先級') }}<select v-model="form.priority"><option v-for="item in PRIORITIES" :key="item.id" :value="item.id">{{ t(item.label) }}</option></select></label>
    <MarkdownEditor v-model="form.description" :project-id="projectId" :label="t('描述')" :maxlength="6000" :disabled="busy" />
    <PagedSelect v-model="tagChoice" :context="projectId" :load="tags" :label="t('標籤')" :disabled="busy || form.tagIds.length >= 20" @choose="chooseTag" />
    <ul><li v-for="id in form.tagIds" :key="id">{{ tagNames[id] || id }} <button type="button" class="text-button" @click="form.tagIds = form.tagIds.filter(tag => tag !== id)">{{ t('移除') }}</button></li></ul>
    <footer class="settings-footer"><button class="button primary" :disabled="!dirty">{{ busy ? t('儲存中…') : t('儲存範本') }}</button><button v-if="selected" type="button" class="text-button" @click="save(true)">{{ t('刪除範本') }}</button></footer>
  </fieldset></form>
</section>
</template>
