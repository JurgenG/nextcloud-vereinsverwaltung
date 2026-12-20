<!--
  - SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
  <!-- The chosen values of a selection field as small labels in the colors the club gave them (#83). -->
  <span v-if="choices.length" class="choice-labels">
    <span v-for="c in choices" :key="c" :class="['choice-label', choiceColor(field, c)]" :title="c">{{ c }}</span>
  </span>
  <span v-else>–</span>
</template>

<script>
import { computed } from 'vue'
import { choiceColor, valueList } from '../customFields'

export default {
  name: 'ChoiceLabels',
  props: {
    field: { type: Object, required: true },
    // the stored value: one choice, or a JSON list of them
    value: { type: [String, Array], default: null },
  },
  setup(props) {
    const choices = computed(() => {
      if (props.field.type === 'multiselect') return valueList(props.value)
      return props.value ? [String(props.value)] : []
    })
    return { choices, choiceColor }
  },
}
</script>

<style scoped>
.choice-labels { display: inline-flex; flex-wrap: wrap; gap: 4px; max-width: 260px; }
.choice-label {
  max-width: 100%;
  padding: 1px 8px;
  overflow: hidden;
  border: 1px solid transparent;
  border-radius: 10px;
  font-size: 12px;
  line-height: 18px;
  text-overflow: ellipsis;
  white-space: nowrap;
}
/* Fixed pairs of background and text, at least 4.5:1, so a label looks the same in the light and the dark theme.
   A choice without a color is an outline in the theme's own colors. */
.choice-label:not(.red, .orange, .yellow, .green, .teal, .blue, .purple, .gray) { border-color: var(--color-border-dark); color: var(--color-main-text); }
.red { background: #b3261e; color: #fff; }
.orange { background: #f0a04b; color: #1f1f1f; }
.yellow { background: #f5d547; color: #1f1f1f; }
.green { background: #2e7d32; color: #fff; }
.teal { background: #00796b; color: #fff; }
.blue { background: #1565c0; color: #fff; }
.purple { background: #6a1b9a; color: #fff; }
.gray { background: #5f6368; color: #fff; }
</style>
