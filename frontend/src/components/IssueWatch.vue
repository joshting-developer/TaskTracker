<script setup>
import { ref, watch } from 'vue';
import { api } from '../api/index.js';
import { t } from '../i18n/index.js';
const props = defineProps({ projectId: String, issueId: String });
const watching = ref(false), loading = ref(false), error = ref('');
let generation = 0;
watch(() => [props.projectId, props.issueId], async () => {
  const current = ++generation;
  watching.value = false; error.value = ''; loading.value = true;
  try { const result = await api.issueWatch(props.projectId, props.issueId); if (current === generation) watching.value = result.watching; }
  catch (failure) { if (current === generation) error.value = failure.message; }
  finally { if (current === generation) loading.value = false; }
}, { immediate: true });
async function toggle() {
  if (loading.value) return;
  const current = generation;
  loading.value = true; error.value = '';
  try { const result = await api.setIssueWatch(props.projectId, props.issueId, { watching: !watching.value, requestId: crypto.randomUUID() }); if (current === generation) watching.value = result.watching; }
  catch (failure) { if (current === generation) error.value = failure.message; }
  finally { if (current === generation) loading.value = false; }
}
</script>
<template><div><button class="button secondary" :disabled="loading" :aria-pressed="watching" @click="toggle">{{ watching ? t('取消追蹤') : t('追蹤任務') }}</button><p v-if="error" role="alert" class="error-box">{{ t(error) }}</p></div></template>
