<script setup>
import { computed, ref, watch } from 'vue';
import { api } from '../api/index.js';
import { t } from '../i18n/index.js';
import { useLeaveGuard } from '../ui/leaveGuard.js';
const props = defineProps({ projectId: String, workspaceId: String });
const data = ref(null), busy = ref(false), error = ref(''), message = ref(''), password = ref(''), clearPassword = ref(false), tested = ref(false);
const kinds = [{id:'assigned',label:'指派任務'},{id:'comment',label:'新留言'},{id:'status',label:'狀態調整'},{id:'status_important',label:'重要狀態'},{id:'epic',label:'Epic 需要重新確認'},{id:'mention',label:'提及你'}];
const signature = () => JSON.stringify([data.value, password.value, clearPassword.value]);
const baseline = ref('');
const dirty = computed(() => Boolean(data.value && signature() !== baseline.value));
useLeaveGuard(() => dirty.value);
let generation = 0;
watch(() => [props.projectId, props.workspaceId], async () => {
  const current = ++generation; data.value = null; error.value = ''; password.value = ''; tested.value = false;
  try { const next = await api.notificationSettings(props.projectId); if (current === generation) { data.value = next; baseline.value = signature(); } }
  catch (failure) { if (current === generation) error.value = failure.message; }
}, { immediate: true });
async function save(test = false) {
  if (busy.value || !data.value) return;
  busy.value = true; error.value = ''; message.value = '';
  const current = generation;
  const input = { expectedRevision: data.value.revision, requestId: crypto.randomUUID() };
  if (props.projectId) input.disabledKinds = [...data.value.disabledKinds];
  else {
    for (const field of ['host','port','encryption','username','fromAddress','fromName','enabled','emailEvents']) input[field] = data.value[field];
    if (password.value || clearPassword.value) input.password = clearPassword.value ? '' : password.value;
  }
  try {
    const next = await api.saveNotificationSettings(props.projectId, input, test);
    if (current !== generation) return;
    if (test) { data.value.revision = next.revision; tested.value = true; message.value = t('SMTP連線測試成功'); }
    else { data.value = next; password.value = ''; clearPassword.value = false; tested.value = next.verified; baseline.value = signature(); message.value = t('通知設定已儲存'); }
  } catch (failure) { if (current === generation) { error.value = failure.message; tested.value = false; } }
  finally { if (current === generation) busy.value = false; }
}
function toggle(kind, checked) {
  const field = props.projectId ? 'disabledKinds' : 'emailEvents';
  const add = props.projectId ? !checked : checked;
  data.value[field] = add ? [...new Set([...data.value[field], kind])] : data.value[field].filter(value => value !== kind);
}
</script>
<template>
<section class="notification-settings"><h2>{{ projectId ? t('專案通知設定') : t('工作空間郵件設定') }}</h2>
<p v-if="error" class="error-box" role="alert">{{ t(error) }}</p><p v-if="message" role="status">{{ message }}</p>
<form v-if="data" @submit.prevent="save(false)"><fieldset :disabled="busy">
<template v-if="!projectId"><div class="smtp-fields">
<label class="field">{{ t('SMTP主機') }}<input v-model="data.host" required maxlength="253" autocomplete="off" /></label>
<label class="field">{{ t('SMTP連接埠') }}<input v-model.number="data.port" type="number" min="1" max="65535" required /></label>
<label class="field">{{ t('加密方式') }}<select v-model="data.encryption"><option value="tls">STARTTLS</option><option value="ssl">SMTPS</option><option value="none">{{ t('不加密（僅本機）') }}</option></select></label>
<label class="field">{{ t('SMTP帳號') }}<input v-model="data.username" autocomplete="off" /></label>
<label class="field">{{ t('SMTP密碼') }}<input v-model="password" type="password" autocomplete="new-password" :placeholder="data.passwordSet ? t('已設定密碼，留空沿用') : ''" /></label>
<label><input v-model="clearPassword" type="checkbox" />{{ t('清除已存密碼') }}</label>
<label class="field">{{ t('寄件人信箱') }}<input v-model="data.fromAddress" type="email" required /></label>
<label class="field">{{ t('寄件人名稱') }}<input v-model="data.fromName" maxlength="200" /></label></div>
<button class="button secondary" type="button" @click="save(true)">{{ t('測試SMTP連線') }}</button>
<label class="mail-enabled"><input v-model="data.enabled" type="checkbox" :disabled="!data.verified && !tested" />{{ t('啟用任務通知寄信') }}</label>
</template>
<p>{{ projectId ? t('關閉的類型不會產生新任務通知；紙條不受影響') : t('選擇要寄信的任務通知；系統信使用平台SMTP') }}</p>
<div class="notification-kinds"><label v-for="kind in kinds" :key="kind.id"><input type="checkbox" :checked="projectId ? !data.disabledKinds.includes(kind.id) : data.emailEvents.includes(kind.id)" @change="toggle(kind.id,$event.target.checked)" />{{ t(kind.label) }}</label></div>
<button class="button primary" :disabled="busy">{{ busy ? t('儲存中…') : t('儲存通知設定') }}</button>
</fieldset></form><p v-else-if="!error" role="status">{{ t('載入中…') }}</p></section>
</template>
<style scoped>
.notification-settings { margin-top:24px; padding-block:16px; border-top:1px solid #e5e2ed; }.notification-settings h2 { font-size:20px; margin-bottom:16px; }.notification-settings fieldset { border:0; padding:0; min-width:0; }.smtp-fields { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:16px; }.notification-kinds { display:flex; flex-wrap:wrap; gap:16px; margin-block:16px; }.notification-kinds label,.mail-enabled { display:flex; align-items:center; gap:8px; min-height:44px; }.notification-settings input,.notification-settings select { min-height:44px; }.notification-settings input[type=checkbox] { min-height:20px; width:20px; }.notification-settings button { min-height:44px; }.mail-enabled { margin-block:12px; }@media(max-width:600px) { .smtp-fields { grid-template-columns:1fr; } }
</style>
