<template>
  <input-wrapper v-bind="inputWrapperProps" :group-label-id="tableLabelId">
    <template v-if="$slots.label" #label>
      <slot name="label" />
    </template>
    <div
      :class="ui.container({ class: props.ui?.slots?.container })"
      :style="inputStyle"
    >
      <table
        class="w-full table-auto"
        :aria-labelledby="(label || accessibleLabel) && !$slots.label ? tableLabelId : undefined"
        :aria-label="$slots.label ? label || accessibleLabel : undefined"
      >
        <thead class="">
          <tr>
            <td class="ltr:text-left rtl:text-right w-auto max-w-xs" :class="ui.headerCell({ class: props.ui?.slots?.headerCell })" />
            <th
              v-for="(column, columnIndex) in columns"
              :key="column"
              :id="`${tableLabelId}-column-${columnIndex}`"
              scope="col"
              class="font-normal"
              :class="[
                ['minimal', 'transparent'].includes(resolvedTheme) ? '' : 'ltr:border-l rtl:border-r rtl:!border-l-0',
                'max-w-24 overflow-hidden',
                ui.cell({ class: props.ui?.slots?.cell })
              ]"
            >
              <div :class="ui.headerCell({ class: props.ui?.slots?.headerCell })">
                {{ column }}
              </div>
            </th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="(row, rowIndex) in rows"
            :key="rowIndex"
            class="border-t border-neutral-300 dark:border-neutral-600"
          >
            <th :id="`${tableLabelId}-row-${rowIndex}`" scope="row" class="ltr:text-left rtl:text-right w-auto max-w-24 overflow-hidden font-normal">
              <div :class="ui.rowCell({ class: props.ui?.slots?.rowCell })">
                {{ row }}
              </div>
            </th>
            <td
              v-for="(column, columnIndex) in columns"
              :key="column"
              class="has-[:focus-visible]:outline-2 has-[:focus-visible]:-outline-offset-2 has-[:focus-visible]:outline-neutral-900 dark:has-[:focus-visible]:outline-neutral-100"
              :class="[
                ['minimal', 'transparent'].includes(resolvedTheme) ? '' : 'ltr:border-l rtl:border-r rtl:!border-l-0',
                ui.cell({ class: props.ui?.slots?.cell }),
                ui.cellHover({ class: props.ui?.slots?.cellHover }),
                ui.option({ class: props.ui?.slots?.option })
              ]"
            >
              <input
                type="radio"
                class="absolute inset-0 size-full m-0 cursor-inherit opacity-0"
                :name="`${tableLabelId}-row-${rowIndex}`"
                :checked="compVal?.[row] === column"
                :disabled="props.disabled"
                :tabindex="!props.disabled && columnIndex === activeColumnIndex(row) ? 0 : -1"
                :aria-labelledby="`${tableLabelId}-row-${rowIndex} ${tableLabelId}-column-${columnIndex}`"
                :aria-describedby="descriptionIds"
                :aria-invalid="hasError || undefined"
                @click="onSelect(row, column)"
                @keydown="onKeyDown($event, row, columnIndex)"
              >
              <div class="pointer-events-none" aria-hidden="true" :class="ui.iconWrapper({ class: props.ui?.slots?.iconWrapper })">
                <RadioButtonIcon
                  v-if="compVal"
                  :key="row+column"
                  :is-checked="compVal[row] === column"
                  :color="color"
                  :theme="resolvedTheme"
                />
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <template v-if="$slots.help" #help>
      <slot name="help" />
    </template>
    <template v-if="$slots.error" #error>
      <slot name="error" />
    </template>
  </input-wrapper>
</template>
<script setup>
import { ref, useId, watch } from "vue"
import { inputProps, useFormInput } from "../useFormInput.js"
import RadioButtonIcon from "../core/components/RadioButtonIcon.vue"
import { matrixInputTheme } from '~/lib/forms/themes/matrix-input.theme.js'

const props = defineProps({
  ...inputProps,
  rows: { type: Array, required: true },
  columns: { type: Array, required: true },
})

const emit = defineEmits(['update:modelValue', 'focus', 'blur'])

const { compVal, inputWrapperProps, inputStyle, descriptionIds, hasError, ui, resolvedTheme } = useFormInput(props, { emit }, {
  variants: matrixInputTheme
})

const tableLabelId = useId()
const lastClearedColumn = ref(new Map())
const activeColumnIndex = row => {
  const selection = compVal.value?.[row] ?? lastClearedColumn.value.get(row)
  return Math.max(0, props.columns.indexOf(selection))
}

const onSelect = (row, column, toggle = true) => {
  if (props.disabled) {
    return
  }

  // Create a new object to ensure reactivity is triggered correctly.
  const newValue = { ...(compVal.value || {}) }

  if (toggle && newValue[row] === column && !props.required) {
    // Unset the value if it's already selected and not required
    lastClearedColumn.value.set(row, column)
    newValue[row] = null
  } else {
    lastClearedColumn.value.delete(row)
    newValue[row] = column
  }
  
  // Assigning a new object to compVal.value will trigger the setter in useFormInput
  compVal.value = newValue
}

const onKeyDown = (event, row, columnIndex) => {
  if (props.disabled) return
  if (event.key === 'Enter' || event.key === ' ') {
    event.preventDefault()
    onSelect(row, props.columns[columnIndex])
    return
  }

  const isRtl = getComputedStyle(event.currentTarget).direction === 'rtl'
  const offsets = {
    ArrowUp: -1,
    ArrowDown: 1,
    ArrowLeft: isRtl ? 1 : -1,
    ArrowRight: isRtl ? -1 : 1,
  }
  const offset = offsets[event.key]
  if (!offset) return

  event.preventDefault()
  const nextIndex = (columnIndex + offset + props.columns.length) % props.columns.length
  onSelect(row, props.columns[nextIndex], false)
  event.currentTarget.closest('tr').querySelectorAll('input[type="radio"]')[nextIndex]?.focus()
}

watch(compVal, (val) => {
  if (!val || typeof val !== 'object') {
    compVal.value = {}
  }
}, { immediate: true, deep: true })
</script>
