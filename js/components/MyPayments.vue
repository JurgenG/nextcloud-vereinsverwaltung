<!--
  - SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
  <!-- Paying online under "My data"; shown only for clubs with a Mollie key (MemberPaymentService::overview()). -->
  <div v-for="c in clubs" :key="c.clubId" class="card">
    <h3>
      {{ t('verein', 'Pay online – {club}', { club: c.club }) }}
      <span v-if="c.testMode" class="badge">{{ t('verein', 'test mode') }}</span>
    </h3>

    <div v-for="f in c.fees" :key="f.id" class="row">
      <span>{{ t('verein', '{fee}: {amount}, due on {date}', { fee: f.description || t('verein', 'Fee'), amount: formatMoney(f.amount), date: formatDate(f.dueDate) }) }}</span>
      <NcButton variant="primary" :disabled="busy" @click="pay(c, f)">{{ f.membershipFee ? t('verein', 'Renew membership') : t('verein', 'Pay now') }}</NcButton>
    </div>

    <div v-if="c.renewal" class="row">
      <span>{{ t('verein', '{fee}: {amount}', { fee: c.renewal.description, amount: formatMoney(c.renewal.amount) }) }}</span>
      <NcButton :variant="c.renewal.early ? 'secondary' : 'primary'" :disabled="busy" @click="renew(c)">{{ t('verein', 'Renew membership') }}</NcButton>
    </div>
    <p v-else-if="!c.fees.length" class="hint">{{ t('verein', 'You have no unpaid fees.') }}</p>

    <form v-if="c.donations" class="row" @submit.prevent="donate(c)">
      <NcTextField v-model="donation[c.clubId]" class="amount" type="number" min="1" max="10000" step="0.01" required :label="t('verein', 'Donation in €')" />
      <NcButton type="submit" variant="secondary" :disabled="busy">{{ t('verein', 'Donate') }}</NcButton>
    </form>
    <p class="hint">{{ t('verein', 'Payments are handled by Mollie on its own page.') }}</p>
  </div>
</template>

<script>
import { ref, reactive, onMounted } from 'vue'
import { showError } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { t } from '@nextcloud/l10n'
import { api } from '../api'
import { confirmAction } from '../confirm'
import { extractErrorMessage } from '../errorMessage'
import { formatMoney, formatDate } from '../format'

export default {
  name: 'MyPayments',
  components: { NcButton, NcTextField },
  emits: ['changed'],
  setup(props, { emit }) {
    const clubs = ref([])
    const donation = reactive({})
    const busy = ref(false)

    const load = async () => {
      try {
        clubs.value = (await api.get('me/payments')).data.clubs
      } catch (error) {
        showError(extractErrorMessage(error, t('verein', 'The online payments could not be loaded')))
      }
    }
    onMounted(load)

    // stays busy after success: the browser is leaving for the payment page
    const go = async (path, data) => {
      busy.value = true
      try {
        window.location.href = (await api.post(path, data)).data.url
      } catch (error) {
        showError(extractErrorMessage(error, t('verein', 'The payment could not be started')))
        // renewing may have created the fee already
        await load()
        emit('changed')
        busy.value = false
      }
    }

    const pay = (club, fee) => go(`me/payments/fees/${fee.id}`, { clubId: club.clubId })
    const renew = async (club) => {
      const r = club.renewal
      if (r.early && !(await confirmAction(t('verein', 'Renew early?'),
        t('verein', 'You have no unpaid fees, so this is an early renewal. {fee}: {amount}, normally due on {date}. The fee is created now and stays unpaid if you do not finish the payment.',
          { fee: r.description, amount: formatMoney(r.amount), date: formatDate(r.dueDate) }),
        { labelConfirm: t('verein', 'Renew now') }))) return
      await go('me/payments/renew', { clubId: club.clubId, period: r.period, amount: r.amount })
    }
    const donate = (club) => go('me/payments/donate', { clubId: club.clubId, amount: donation[club.clubId] })

    return { t, formatMoney, formatDate, clubs, donation, busy, pay, renew, donate }
  }
}
</script>

<style scoped>
.card {
  background: var(--color-main-background);
  border: 1px solid var(--color-border);
  border-radius: 12px;
  padding: 20px;
  margin-bottom: 16px;
}
.card h3 { margin-top: 0; }
.row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 16px; margin-bottom: 12px; }
.amount { flex: 0 1 220px; }
.hint { color: var(--color-text-maxcontrast); }
.badge {
  background: var(--color-primary-element);
  color: var(--color-primary-element-text);
  border-radius: 8px;
  padding: 1px 8px;
  font-size: 12px;
  margin-left: 6px;
}
</style>
