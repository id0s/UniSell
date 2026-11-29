<script setup lang="ts">
import { reactive, ref } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import AdminLayout from '../components/AdminLayout.vue';
import { useAuthStore } from '../stores/auth';
import { apiRequest } from '../lib/api';

interface GatewayField {
  key: string;
  label: string;
  secret: boolean;
  placeholder: string;
}

interface PaymentGatewayItem {
  id: number;
  code: string;
  name: string;
  description: string;
  docs_url: string | null;
  fields: GatewayField[];
  is_active: boolean;
  is_sandbox: boolean;
  fee_customer_va: boolean;
  has_credentials: boolean;
  configured_fields: string[];
  webhook_url: string;
  health_status: string;
  health_message: string | null;
  last_tested_at: string | null;
}

const auth = useAuthStore();
const message = ref('');
const openCode = ref<string | null>(null);
const busyCode = ref<string | null>(null);
const copiedUrl = ref(false);

const forms = reactive<Record<string, { is_sandbox: boolean; fee_customer_va: boolean; credentials: Record<string, string> }>>({});

const { data, refetch } = useQuery({
  queryKey: ['admin-payment-gateways'],
  queryFn: () => apiRequest<{ data: PaymentGatewayItem[] }>('/admin/payment-gateways', {}, auth.token),
});

function toggleConfig(g: PaymentGatewayItem) {
  if (openCode.value === g.code) {
    openCode.value = null;
    return;
  }
  const creds: Record<string, string> = {};
  for (const f of g.fields) {
    creds[f.key] = '';
  }
  forms[g.code] = {
    is_sandbox: g.is_sandbox,
    fee_customer_va: g.fee_customer_va,
    credentials: creds,
  };
  openCode.value = g.code;
}

async function saveGateway(g: PaymentGatewayItem) {
  const form = forms[g.code];
  if (!form) return;
  busyCode.value = g.code;
  message.value = '';
  try {
    const cleanCreds: Record<string, string> = {};
    for (const [k, v] of Object.entries(form.credentials)) {
      if (v && v.trim() !== '') {
        cleanCreds[k] = v.trim();
      }
    }
    await apiRequest(
      `/admin/payment-gateways/${g.code}`,
      {
        method: 'PUT',
        body: JSON.stringify({
          is_sandbox: form.is_sandbox,
          fee_customer_va: form.fee_customer_va,
          credentials: Object.keys(cleanCreds).length ? cleanCreds : undefined,
        }),
      },
      auth.token
    );
    message.value = `Konfigurasi ${g.name} tersimpan & terenkripsi AES-256.`;
    openCode.value = null;
    await refetch();
  } catch (e: any) {
    message.value = e?.message || `Gagal menyimpan konfigurasi ${g.name}.`;
  } finally {
    busyCode.value = null;
  }
}

async function activateGateway(g: PaymentGatewayItem) {
  busyCode.value = g.code;
  message.value = '';
  try {
    await apiRequest(`/admin/payment-gateways/${g.code}/activate`, { method: 'POST' }, auth.token);
    message.value = `${g.name} sekarang menjadi Payment Gateway aktif untuk storefront!`;
    await refetch();
  } catch (e: any) {
    message.value = e?.message || `Gagal mengaktifkan ${g.name}.`;
  } finally {
    busyCode.value = null;
  }
}

async function testGateway(g: PaymentGatewayItem) {
  busyCode.value = g.code;
  message.value = '';
  try {
    const res = await apiRequest<{ data: PaymentGatewayItem }>(
      `/admin/payment-gateways/${g.code}/test`,
      { method: 'POST' },
      auth.token
    );
    message.value = `Tes koneksi ${g.name}: ${res.data.health_status} â€” ${res.data.health_message}`;
    await refetch();
  } catch (e: any) {
    message.value = e?.message || `Tes koneksi ${g.name} gagal.`;
  } finally {
    busyCode.value = null;
  }
}

async function copyWebhook(url: string) {
  try {
    await navigator.clipboard.writeText(url);
    copiedUrl.value = true;
    setTimeout(() => {
      copiedUrl.value = false;
    }, 2000);
  } catch {
    message.value = `Webhook URL: ${url}`;
  }
}
</script>

<template>
  <AdminLayout
    section="Finance"
    title="Payment Gateways"
    subtitle="Hubungkan payment gateway pilihanmu (Tripay, Duitku, Midtrans, Xendit) â€” kredensial dienkripsi AES-256 dan hanya 1 gateway aktif pada satu waktu."
  >
    <div
      v-if="message"
      class="p-3.5 rounded-xl border text-xs font-medium"
      style="background: var(--surface-2); border-color: var(--border); color: var(--text)"
    >
      {{ message }}
    </div>

    <!-- Webhook Callback URL Info Card -->
    <section
      v-if="data?.data?.[0]?.webhook_url"
      class="unisell-card p-4 flex flex-wrap items-center justify-between gap-3"
    >
      <div class="space-y-0.5 min-w-0">
        <div class="text-xs font-bold">Webhook Callback URL (Tempel di Dashboard Gateway)</div>
        <div class="text-xs font-mono-code truncate" style="color: var(--muted)">
          {{ data.data[0].webhook_url }}
        </div>
      </div>
      <button
        type="button"
        class="unisell-btn-secondary text-xs shrink-0"
        @click="copyWebhook(data.data[0].webhook_url)"
      >
        {{ copiedUrl ? 'Tersalin!' : 'Salin URL Webhook' }}
      </button>
    </section>

    <!-- Gateways Grid -->
    <section class="grid grid-cols-1 lg:grid-cols-2 gap-4">
      <div
        v-for="g in data?.data || []"
        :key="g.code"
        class="unisell-card p-5 space-y-4 transition"
        :style="g.is_active ? { borderColor: 'var(--primary)' } : {}"
      >
        <div class="flex items-start justify-between gap-3">
          <div class="space-y-1">
            <div class="flex items-center gap-2">
              <h3 class="text-base font-bold">{{ g.name }}</h3>
              <span
                v-if="g.is_active"
                class="px-2 py-0.5 rounded-md text-[10px] font-bold uppercase font-mono-code"
                style="background: var(--primary); color: var(--primary-fg)"
              >
                Aktif
              </span>
            </div>
            <p class="text-xs leading-relaxed" style="color: var(--muted)">
              {{ g.description }}
            </p>
          </div>

          <div class="flex flex-col items-end gap-1 shrink-0">
            <span
              class="unisell-badge text-[11px]"
              :style="{ color: g.health_status === 'healthy' ? 'var(--success)' : g.health_status === 'down' ? 'var(--danger)' : 'var(--warning)' }"
            >
              â— {{ g.health_status }}
            </span>
            <span class="text-[10px] font-mono-code" style="color: var(--muted)">
              {{ g.is_sandbox ? 'Sandbox' : 'Production' }}
            </span>
          </div>
        </div>

        <div v-if="g.health_message" class="text-[11px] font-mono-code px-3 py-2 rounded-lg" style="background: var(--surface-2); color: var(--muted)">
          {{ g.health_message }}
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <button
            v-if="g.fields.length"
            type="button"
            class="unisell-btn-secondary text-xs"
            @click="toggleConfig(g)"
          >
            {{ openCode === g.code ? 'Tutup Form' : g.has_credentials ? 'Ubah Kredensial' : 'Atur Kredensial' }}
          </button>

          <button
            type="button"
            class="unisell-btn-secondary text-xs"
            :disabled="busyCode === g.code"
            @click="testGateway(g)"
          >
            Tes Koneksi
          </button>

          <button
            v-if="!g.is_active"
            type="button"
            class="unisell-btn-primary text-xs"
            :disabled="busyCode === g.code"
            @click="activateGateway(g)"
          >
            Aktifkan Gateway
          </button>

          <a
            v-if="g.docs_url"
            :href="g.docs_url"
            target="_blank"
            rel="noopener"
            class="text-xs no-underline ml-auto"
            style="color: var(--muted)"
          >
            Docs â†—
          </a>
        </div>

        <!-- Inline Config Form -->
        <form
          v-if="openCode === g.code && forms[g.code]"
          class="p-4 rounded-xl border space-y-3"
          style="background: var(--surface-2); border-color: var(--border)"
          @submit.prevent="saveGateway(g)"
        >
          <div class="text-xs font-bold">
            Kredensial {{ g.name }} (Terenkripsi AES-256)
          </div>

          <div class="grid grid-cols-1 gap-2.5">
            <div v-for="field in g.fields" :key="field.key" class="space-y-1">
              <label class="text-[11px] font-medium flex items-center justify-between">
                <span>{{ field.label }}</span>
                <span
                  v-if="g.configured_fields.includes(field.key)"
                  class="text-[10px] font-mono-code"
                  style="color: var(--success)"
                >
                  âœ“ Tersimpan (kosongkan jika tidak diubah)
                </span>
              </label>
              <input
                v-model="forms[g.code].credentials[field.key]"
                :type="field.secret ? 'password' : 'text'"
                class="unisell-input text-xs font-mono-code"
                :placeholder="field.placeholder"
              />
            </div>
          </div>

          <div class="flex flex-col sm:flex-row gap-3 pt-1">
            <label class="flex items-center gap-2 text-xs cursor-pointer">
              <input v-model="forms[g.code].is_sandbox" type="checkbox" />
              <span>Mode Sandbox / Testing</span>
            </label>
            <label class="flex items-center gap-2 text-xs cursor-pointer">
              <input v-model="forms[g.code].fee_customer_va" type="checkbox" />
              <span>Bebankan biaya admin VA ke pembeli</span>
            </label>
          </div>

          <button type="submit" class="unisell-btn-primary text-xs" :disabled="busyCode === g.code">
            Simpan Kredensial Terenkripsi
          </button>
        </form>
      </div>
    </section>
  </AdminLayout>
</template>
