<script setup>
import { computed, ref, watch } from 'vue';
import { api } from '../api/index.js';
import { t } from '../i18n/index.js';
import TodoNotifications from './TodoNotifications.vue';
const props = defineProps({ workspaceId: String, version: String, unread: Number });
const emit = defineEmits(['close', 'open', 'read']);
const tab = ref('all'), page = ref(1), result = ref(null), loading = ref(false), marking = ref(false), error = ref('');
let generation = 0;
async function load() {
  const current = ++generation; loading.value = true; error.value = ''; result.value = null;
  try { const next = await api.inbox({ tab: tab.value, page: page.value, perPage: 20 }); if (current === generation) result.value = next; }
  catch (failure) { if (current === generation) error.value = failure.message; }
  finally { if (current === generation) loading.value = false; }
}
watch(() => [props.workspaceId, props.version, tab.value, page.value], load, { immediate: true });
const notifications = computed(() => (result.value?.items || []).map(item => ({ ...item, title: item.subject, event: item.kind, actor: item.type === 'issue' ? item.subject : item.actor })));
async function readAll() {
  if (marking.value || !result.value) return;
  marking.value = true; error.value = '';
  const input = { tab: tab.value, before: result.value.loadedAt, requestId: crypto.randomUUID() };
  try { await api.readInboxAll(input); await load(); emit('read'); }
  catch (failure) { error.value = failure.message; }
  finally { marking.value = false; }
}
function select(value) { page.value = 1; tab.value = value; }
</script>
<template><TodoNotifications :notifications="notifications" :loading="loading" :error="error" :marking="marking" :unread="unread" :page="page" :page-count="result?.lastPage || 1" @read-all="readAll" @page="page=$event" @reload="load" @close="emit('close')" @open="emit('open',$event)">
  <nav class="inbox-tabs" :aria-label="t('通知分類')"><button v-for="choice in [{id:'all',label:'全部'},{id:'issues',label:'任務'},{id:'todos',label:'紙條'}]" :key="choice.id" class="button secondary" :aria-pressed="tab===choice.id" @click="select(choice.id)">{{ t(choice.label) }}</button></nav>
</TodoNotifications></template>
<style scoped>.inbox-tabs { display:flex; gap:8px; margin-bottom:16px; flex-wrap:wrap; }.inbox-tabs button { min-height:44px; }.inbox-tabs button[aria-pressed="true"] { color:#5844a0; border-color:#6653bd; background:#f6f4ff; }</style>
