<template>
  <div
    v-if="isSelect"
    class="mt-6 border-t pt-4"
    data-testid="option-logic-editor"
  >
    <p class="text-xs font-medium text-gray-600">
      Options
    </p>
    <p class="text-xs text-neutral-400 mt-1 mb-3">
      Each option starts available, closed (greyed out) or hidden, and one rule can change that.
      Respondents can only choose available options: one they had chosen is taken away when it
      stops being available.
    </p>

    <div
      v-for="row in rows"
      :key="row.key"
      class="mb-2 rounded-lg border border-gray-200"
    >
      <button
        type="button"
        class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm"
        :aria-expanded="expanded === row.key"
        @click="expanded = expanded === row.key ? null : row.key"
      >
        <span class="flex-grow truncate">{{ row.label }}</span>
        <UBadge
          size="sm"
          variant="subtle"
          :color="hasRule(row.option) || startState(row.option) !== 'available' ? 'primary' : 'neutral'"
        >
          {{ summary(row.option) }}
        </UBadge>
        <UIcon
          :name="expanded === row.key ? 'i-heroicons-chevron-up' : 'i-heroicons-chevron-down'"
          class="h-4 w-4 shrink-0 text-gray-400"
        />
      </button>

      <div
        v-if="expanded === row.key"
        class="space-y-3 px-3 pb-3"
      >
        <div>
          <p class="mb-1 text-xs text-gray-600">
            Starts
          </p>
          <USelect
            :model-value="startState(row.option)"
            :items="stateItems"
            value-key="value"
            size="sm"
            class="w-full"
            aria-label="Starts"
            @update:model-value="setStartState(row, $event)"
          />
          <p
            v-if="startState(row.option) === 'hidden'"
            class="mt-1 text-xs text-neutral-400"
          >
            Not offered, and a link cannot choose it; submissions that have it keep it. A Show
            option rule can offer it.
          </p>
        </div>

        <div>
          <p class="mb-1 text-xs text-gray-600">
            When following condition(s) are true
          </p>
          <UPopover
            :content="{ align: 'start', side: 'left', sideOffset: 8 }"
            :ui="{ content: 'w-[650px] overflow-hidden' }"
            arrow
          >
            <UButton
              :color="conditionCount(row.option) ? 'primary' : 'neutral'"
              :variant="conditionCount(row.option) ? 'subtle' : 'outline'"
              :icon="conditionCount(row.option) ? 'i-heroicons-cog-8-tooth-16-solid' : 'i-heroicons-plus'"
              size="sm"
              class="w-full justify-start font-medium"
            >
              {{ conditionCount(row.option) ? `${conditionCount(row.option)} rule${conditionCount(row.option) > 1 ? 's' : ''}` : 'Add rule' }}
            </UButton>
            <template #content>
              <ScrollableContainer
                direction="both"
                max-width-class="max-w-[650px]"
                max-height-class="max-h-96"
                :fade-class="'from-white via-white/80 to-transparent'"
                left-fade-width="w-4"
                right-fade-width="w-4"
                top-fade-height="h-4"
                bottom-fade-height="h-4"
                :scroll-tolerance="5"
              >
                <condition-editor
                  class="w-full p-4"
                  :model-value="row.option?.logic?.conditions ?? null"
                  :form="form"
                  @update:model-value="setConditions(row, $event)"
                />
              </ScrollableContainer>
            </template>
          </UPopover>
        </div>

        <div>
          <p class="mb-1 text-xs text-gray-600">
            Then
          </p>
          <USelect
            :model-value="ruleAction(row.option)"
            :items="actionItems(row.option)"
            value-key="value"
            size="sm"
            class="w-full"
            placeholder="Choose an action..."
            aria-label="Then"
            @update:model-value="setAction(row, $event)"
          />
        </div>

        <div v-if="canBeClosed(row.option)">
          <p class="mb-1 text-xs text-gray-600">
            Note while closed
          </p>
          <UInput
            :model-value="row.option?.closed_note || ''"
            size="sm"
            class="w-full"
            placeholder="e.g. Full"
            maxlength="255"
            aria-label="Note while closed"
            @update:model-value="setNote(row, $event)"
          />
        </div>

        <UButton
          v-if="hasRule(row.option)"
          color="neutral"
          variant="ghost"
          size="xs"
          icon="i-mdi-clear-outline"
          class="text-neutral-500"
          @click="clearRule(row)"
        >
          Clear rule
        </UButton>
      </div>
    </div>
  </div>
</template>

<script setup>
import ConditionEditor from './ConditionEditor.client.vue'
import ScrollableContainer from '~/components/dashboard/ScrollableContainer.vue'
import { OPTION_ACTIONS, defaultOptionState } from '~/lib/forms/option-states.js'

const props = defineProps({
  field: { type: Object, required: true },
  form: { type: Object, required: true },
})

const isSelect = computed(() => ['select', 'multi_select'].includes(props.field?.type))
const expanded = ref(null)

const stateItems = [
  { label: 'Available', value: 'available' },
  { label: 'Closed', value: 'closed' },
  { label: 'Hidden', value: 'hidden' },
]
const actionLabels = {
  'hide-option': 'Hide option',
  'close-option': 'Close option',
  'show-option': 'Show option',
  'open-option': 'Open option',
}

// One row per option, then Other (the respondent's own answer) when the field has it
const rows = computed(() => {
  const options = props.field?.[props.field.type]?.options || []
  const list = options.map((option, index) => ({
    key: `option-${option.id ?? index}`,
    index,
    label: option.name,
    option,
  }))
  if (props.field?.allow_creation === true) {
    list.push({ key: 'other', index: null, label: 'Other (own answer)', option: props.field.other_option || {} })
  }
  return list
})

const startState = option => defaultOptionState(option)
const ruleAction = option => option?.logic?.actions?.[0] ?? null
const hasRule = option => !!option?.logic?.conditions || !!ruleAction(option)
const actionItems = option => OPTION_ACTIONS[startState(option)].map(value => ({ label: actionLabels[value], value }))
const canBeClosed = option => startState(option) === 'closed' || ruleAction(option) === 'close-option'

function conditionCount(option) {
  const count = (condition) => {
    if (!condition) return 0
    if (Array.isArray(condition.children)) return condition.children.reduce((total, child) => total + count(child), 0)
    return condition.identifier ? 1 : 0
  }
  return count(option?.logic?.conditions)
}

function summary(option) {
  const state = stateItems.find(item => item.value === startState(option)).label
  return hasRule(option) ? `${state} · rule` : state
}

// Write the option's settings back, leaving out the empty ones
function update(row, changes) {
  const merged = { ...row.option, ...changes }
  for (const key of Object.keys(changes)) {
    if (merged[key] === undefined || merged[key] === null || merged[key] === '') delete merged[key]
  }
  if (row.index === null) {
    props.field.other_option = merged
    return
  }
  const type = props.field.type
  const options = [...(props.field[type]?.options || [])]
  options[row.index] = merged
  props.field[type] = { ...props.field[type], options }
}

function logicWith(row, changes) {
  const logic = { conditions: null, actions: [], ...(row.option?.logic || {}), ...changes }
  return logic.conditions || logic.actions.length ? logic : undefined
}

function setStartState(row, state) {
  const changes = { default_state: state === 'available' ? undefined : state }
  // The action must suit the new start: keep the conditions, choose the action again
  if (ruleAction(row.option) && !OPTION_ACTIONS[state].includes(ruleAction(row.option))) {
    changes.logic = logicWith(row, { actions: [] })
  }
  update(row, changes)
}

function setConditions(row, conditions) {
  update(row, { logic: logicWith(row, { conditions: conditions ?? null }) })
}

function setAction(row, action) {
  update(row, { logic: logicWith(row, { actions: action ? [action] : [] }) })
}

function setNote(row, note) {
  update(row, { closed_note: note })
}

function clearRule(row) {
  update(row, { logic: undefined })
}
</script>
