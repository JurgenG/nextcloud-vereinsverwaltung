<!--
  - SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
  <div v-if="donations.length || enabled" class="donations">
    <h2>{{ t('verein', 'Donations') }}</h2>
    <p class="hint">{{ t('verein', 'Online donations by members. They are not fees and appear neither in the fee statistics nor in the SEPA export.') }}</p>
    <div v-if="donations.length" class="table-scroll">
      <table>
        <thead><tr><th>{{ t('verein', 'Member') }}</th><th>{{ t('verein', 'Paid on') }}</th><th class="num">{{ t('verein', 'Amount') }}</th></tr></thead>
        <tbody>
          <tr v-for="d in donations" :key="d.id"><td>{{ d.name }}</td><td>{{ formatDate(d.paidAt.slice(0, 10)) }}</td><td class="num">{{ formatMoney(d.amount) }}</td></tr>
        </tbody>
        <tfoot><tr><td colspan="2">{{ t('verein', 'Total') }}</td><td class="num">{{ formatMoney(donations.reduce((sum, d) => sum + d.amount, 0)) }}</td></tr></tfoot>
      </table>
    </div>
    <p v-else>{{ t('verein', 'No donations yet.') }}</p>
  </div>
</template>

<script>
import { ref, computed, onMounted } from 'vue'
import { showError } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { api } from '../api'
import { extractErrorMessage } from '../errorMessage'
import { formatMoney, formatDate } from '../format'
import { currentClub } from '../store/club'

export default {
  name: 'Donations',
  setup() {
    const donations = ref([])
    onMounted(async () => {
      try {
        donations.value = (await api.get('donations')).data.donations
      } catch (error) {
        showError(extractErrorMessage(error, t('verein', 'The donations could not be loaded')))
      }
    })
    return { t, formatMoney, formatDate, donations, enabled: computed(() => !!currentClub.value?.donationsEnabled) }
  }
}
</script>

<style scoped>
.donations {
  border: 1px solid var(--color-border);
  border-radius: 12px;
  padding: 20px 24px;
  margin-bottom: 30px;
}
.donations h2 { margin-top: 0; }
.hint { color: var(--color-text-maxcontrast); }
table { width: 100%; border-collapse: collapse; }
th, td { padding: 8px; text-align: left; border-bottom: 1px solid var(--color-border); }
.num { text-align: right; }
tfoot td { font-weight: 600; border-bottom: none; }
</style>
