<template>
  <div
    ref="select"
    :class="variantSlots.container({ class: ui?.slots?.container })"
  >
    <UPopover
      v-model:open="isOpen"
      :content="{
        align: 'start',
        side: 'bottom',
        sideOffset: 4,
        onOpenAutoFocus: preventAutoFocusScroll
      }"
      :ui="{
        content: 'bg-white dark:!bg-notion-dark-light shadow-xl z-30 overflow-auto ' + borderRadiusClass
      }"
    >
      <template #anchor>
        <div
          :style="inputStyle"
          :class="[variantSlots.anchor({ class: ui?.slots?.anchor }), inputClass]"
        >
        <button
          :id="controlId"
          ref="trigger"
          type="button"
          :disabled="disabled"
          :aria-label="label || undefined"
          :aria-invalid="invalid || undefined"
          :aria-describedby="triggerDescription"
          aria-haspopup="listbox"
          :aria-expanded="isOpen"
          :aria-controls="listboxId"
          :class="variantSlots.button({ class: ui?.slots?.button })"
          @click.stop="toggleDropdown"
          @focus="onFocus"
          @blur="onBlur"
          @keydown="handleButtonKeydown"
        >
          <div
            :class="variantSlots.buttonInner({ class: ui?.slots?.buttonInner })"
          >
            <transition
              name="fade"
              mode="out-in"
            >
              <Loader
                v-if="loading"
                key="loader"
                class="h-6 w-6 text-form mx-auto"
              />
              <div
                v-else-if="hasSelection"
                key="value"
                :id="selectionId"
                class="flex"
              >
                <slot
                  name="selected"
                  :option="modelValue"
                  :toggle="select"
                />
              </div>
              <div
                v-else
                key="placeholder"
              >
                <slot name="placeholder">
                  <div
                    :class="[
                      variantSlots.placeholder({ class: ui?.slots?.placeholder }),
                      { 'py-1': multiple && !loading }
                    ]"
                  >
                    {{ placeholder }}
                  </div>
                </slot>
              </div>
            </transition>
          </div>
          <div
            :class="variantSlots.chevronGradient({ class: ui?.slots?.chevronGradient })"
          />
          <span
            :class="variantSlots.chevronContainer({ class: ui?.slots?.chevronContainer })"
          >
            <Icon
              name="heroicons:chevron-up-down-16-solid" 
              :class="variantSlots.chevronIcon({ class: ui?.slots?.chevronIcon })"
            />
          </span>
        </button>
        <button
          v-if="clearable && showClearButton && !disabled && !isEmpty"
          type="button"
          :aria-label="actionLabel($t('forms.select.clearSelection'))"
          :class="variantSlots.clearButton({ class: ui?.slots?.clearButton })"
          @click.stop.prevent="clear()"
        >
          <Icon
            name="heroicons:x-mark-20-solid"
            :class="variantSlots.clearIcon({ class: ui?.slots?.clearIcon })"
            width="2em"
            dynamic
          />
        </button>
        </div>
      </template>

      <template #content>
        <div
          ref="scrollRef"
          :class="variantSlots.dropdown({ class: ui?.slots?.dropdown })"
          class="w-(--reka-popper-anchor-width)"
          :style="popoverContentStyle"
        >
          <div
            v-if="isSearchable"
            :class="variantSlots.searchContainer({ class: ui?.slots?.searchContainer })"
          >
            <input
              ref="searchInput"
              v-model="searchTerm"
              type="text"
              role="combobox"
              :aria-label="$t('forms.select.search')"
              :aria-expanded="isOpen"
              :aria-controls="listboxId"
              :aria-activedescendant="activeOptionId"
              aria-autocomplete="list"
              :class="variantSlots.searchInput({ class: ui?.slots?.searchInput })"
              :placeholder="allowCreation ? $t('forms.select.searchOrTypeToCreateNew') : $t('forms.select.search')"
              @keydown="handleSearchKeydown"
            >
            <div
              v-if="!searchTerm"
              :class="variantSlots.searchIconContainer({ class: ui?.slots?.searchIconContainer })"
            >
              <Icon
                name="heroicons:magnifying-glass-solid"
                :class="variantSlots.searchIcon({ class: ui?.slots?.searchIcon })"
              />
            </div>
            <button
              v-else
              type="button"
              :aria-label="actionLabel($t('forms.select.clearSearch'))"
              :class="variantSlots.searchClearContainer({ class: ui?.slots?.searchClearContainer })"
              @click.stop="clearSearch()"
              @keydown.esc.prevent="closeDropdownAndFocusTrigger"
            >
              <Icon
                name="heroicons:backspace"
                :class="variantSlots.searchClearIcon({ class: ui?.slots?.searchClearIcon })"
              />
            </button>
          </div>
          <div
            :id="listboxId"
            ref="listbox"
            tabindex="-1"
            role="listbox"
            :aria-label="label || $t('forms.select.options')"
            :aria-busy="loading || undefined"
            :aria-multiselectable="multiple || undefined"
            :aria-required="required || undefined"
            :aria-activedescendant="!isSearchable ? activeOptionId : undefined"
            @keydown="handleDropdownKeydown"
          >
            <div
              v-if="loading"
              class="w-full py-2 flex justify-center"
            >
              <Loader class="h-6 w-6 text-blue-500 mx-auto" />
            </div>
            <div
              v-if="filteredOptions.length > 0"
              :class="variantSlots.optionsContainer({ class: ui?.slots?.optionsContainer })"
            >
              <div
                v-if="virtualizer"
                role="presentation"
                :style="{ height: virtualizer.getTotalSize() + 'px', width: '100%', position: 'relative' }"
              >
                <div
                  v-for="virtualItem in virtualItems"
                  :key="filteredOptions[virtualItem.index] ? filteredOptions[virtualItem.index][optionKey] : virtualItem.index"
                  :id="optionId(virtualItem.index)"
                  role="option"
                  :aria-selected="filteredOptions[virtualItem.index] ? isSelected(filteredOptions[virtualItem.index]) : false"
                  :aria-disabled="disabledOptionsMap[filteredOptions[virtualItem.index]?.[optionKey]] || undefined"
                  :data-index="virtualItem.index"
                  :ref="virtualizer ? virtualizer.measureElement : null"
                  :style="[
                    optionStyle,
                    {
                      position: 'absolute',
                      top: virtualItem.start + 'px',
                      left: '0px',
                      width: '100%'
                    }
                  ]"
                  :class="[
                    variantSlots.option({ class: ui?.slots?.option }),
                    dropdownClass,
                    { 'pr-9': multiple},
                    {
                      'opacity-50 cursor-not-allowed': filteredOptions[virtualItem.index] && disabledOptionsMap[filteredOptions[virtualItem.index][optionKey]],
                      'cursor-pointer hover:bg-gray-100 dark:hover:bg-gray-900': filteredOptions[virtualItem.index] && !disabledOptionsMap[filteredOptions[virtualItem.index][optionKey]],
                      'bg-gray-100 dark:bg-gray-900': highlightedIndex === virtualItem.index
                    }
                  ]"
                  @click.stop="filteredOptions[virtualItem.index] && select(filteredOptions[virtualItem.index])"
                  @mouseenter="highlightedIndex = virtualItem.index"
                >
                  <slot
                    v-if="filteredOptions[virtualItem.index]"
                    name="option"
                    :option="filteredOptions[virtualItem.index]"
                    :selected="isSelected(filteredOptions[virtualItem.index])"
                  />
                </div>
              </div>
              <div v-else>
                <div
                  v-for="(option, index) in filteredOptions"
                  :key="option[optionKey]"
                  :id="optionId(index)"
                  role="option"
                  :aria-selected="isSelected(option)"
                  :aria-disabled="disabledOptionsMap[option?.[optionKey]] || undefined"
                  :style="optionStyle"
                  :class="[
                    variantSlots.option({ class: ui?.slots?.option }),
                    dropdownClass,
                    { 'pr-9': multiple},
                    {
                      'opacity-50 cursor-not-allowed': disabledOptionsMap[option[optionKey]],
                      'cursor-pointer hover:bg-gray-100 dark:hover:bg-gray-900': !disabledOptionsMap[option[optionKey]],
                      'bg-gray-100 dark:bg-gray-900': highlightedIndex === index
                    }
                  ]"
                  @click.stop="select(option)"
                  @mouseenter="highlightedIndex = index"
                >
                  <slot
                    name="option"
                    :option="option"
                    :selected="isSelected(option)"
                  />
                </div>
              </div>
            </div>
            <slot
              v-else-if="!loading && !(allowCreation && searchTerm)"
              name="empty-placeholder"
            >
              <p
                role="option"
                aria-selected="false"
                aria-disabled="true"
                :class="variantSlots.emptyMessage({ class: ui?.slots?.emptyMessage })"
              >
                {{ (allowCreation ? $t('forms.select.typeSomethingToAddAnOption') : $t('forms.select.noOptionAvailable')) }}.
              </p>
            </slot>
            <div
              v-if="allowCreation && searchTerm"
              class="border-t border-neutral-300 p-1"
            >
              <div
                role="option"
                aria-selected="false"
                :style="optionStyle"
                :class="[
                  variantSlots.createOption({ class: ui?.slots?.createOption }),
                  { 'px-3 pr-9': multiple, 'px-3': !multiple },
                  dropdownClass
                ]"
                @click.stop="createOption(searchTerm)"
              >
                {{ $t('forms.select.create') }} <span :class="variantSlots.createLabel({ class: ui?.slots?.createLabel })">{{
                  searchTerm
                }}</span>
              </div>
            </div>
            <slot name="after-options" />
          </div>
        </div>
      </template>
    </UPopover>
  </div>
</template>

<script>
import { tv } from "tailwind-variants"
import { vSelectTheme } from "~/lib/forms/themes/v-select.theme.js"
import { applyExclusiveOptions } from "~/lib/forms/exclusive-options.js"

let fuseModulePromise = null
let virtualizerModulePromise = null

function createDebounced(callback, delay) {
  let timeoutId = null
  const debounced = (...args) => {
    clearTimeout(timeoutId)
    timeoutId = setTimeout(() => callback(...args), delay)
  }
  debounced.clear = () => clearTimeout(timeoutId)
  return debounced
}

export default {
  name: 'VSelect',
  components: {},
  directives: {},
  setup() {
    return {
      generatedId: useId()
    }
  },
  props: {
    id: { type: String, default: null },
    label: { type: String, default: null },
    describedBy: { type: String, default: null },
    invalid: { type: Boolean, default: false },
    data: Array,
    modelValue: { default: null, type: [String, Number, Array, Object, Boolean] },
    inputClass: { type: String, default: null },
    dropdownClass: { type: String, default: 'w-full' },
    loading: { type: Boolean, default: false },
    required: { type: Boolean, default: false },
    multiple: { type: Boolean, default: false },
    searchable: { type: Boolean, default: false },
    clearable: { type: Boolean, default: false },
    hasError: { type: Boolean, default: false },
    remote: { type: Function, default: null },
    searchKeys: { type: Array, default: () => ['name'] },
    optionKey: { type: String, default: 'id' },
    emitKey: { type: String, default: null },
    color: { type: String, default: '#3B82F6' },
    placeholder: { type: String, default: null },
    uppercaseLabels: { type: Boolean, default: true },
    showClearButton: { type: Boolean, default: true },
    theme: {type: String, default: null},
    size: {type: String, default: null}, 
    borderRadius: {type: String, default: null},
    ui: {type: Object, default: () => ({})},
    allowCreation: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    minSelection: { type: Number, default: null },
    maxSelection: { type: Number, default: null },
    fuseOptions: { type: Object, default: () => ({}) },
    searchDebounceMs: { type: Number, default: 150 },
    minSearchLength: { type: Number, default: 1 },
    fuzzySearchThreshold: { type: Number, default: 0 },
    virtualizationThreshold: { type: Number, default: 100 },
    // Explicit popover width control. Accepts number (px) or CSS length string.
    popoverWidth: { type: [String, Number], default: null }
  },
  emits: ['update:modelValue', 'update-options', 'focus', 'blur'],
  data () {
    return {
      isOpen: false,
      searchTerm: '',
        debouncedTerm: '',
      defaultValue: this.modelValue ?? null,
      isFocused: false,
        virtualizer: null,
        fuse: null,
        fuseIndex: null,
        updateDebouncedTerm: null,
        highlightedIndex: -1
    }
  },
  computed: {
    controlId() {
      return this.id || `v-select-${this.generatedId}`
    },
    listboxId() {
      return `${this.controlId}-listbox`
    },
    selectionId() {
      return `${this.controlId}-selection`
    },
    triggerDescription() {
      return [this.describedBy, this.label && !this.isEmpty && this.selectionId]
        .filter(Boolean).join(' ') || undefined
    },
    virtualItems() {
      return this.virtualizer?.getVirtualItems() ?? []
    },
    activeOptionId() {
      const index = this.highlightedIndex
      if (!this.filteredOptions[index]) return undefined
      if (this.virtualizer && !this.virtualItems.some(item => item.index === index)) return undefined
      return this.optionId(index)
    },
    // Resolve theme values with proper reactivity
    resolvedTheme() {
      return this.theme || 'default'
    },
    resolvedSize() {
      return this.size || 'md'
    },
    resolvedBorderRadius() {
      return this.borderRadius || 'small'
    },

    // Create select variants with UI prop merging
    vSelectVariants() {
      return tv(vSelectTheme, this.ui)
    },

    // Single variant computation
    variantSlots() {
      return this.vSelectVariants({
        theme: this.resolvedTheme,
        size: this.resolvedSize,
        borderRadius: this.resolvedBorderRadius,
        hasError: this.hasError,
        disabled: this.disabled,
        focused: this.isFocused,
        isOpen: this.isOpen,
        multiple: this.multiple,
        searchable: this.isSearchable
      })
    },

    // Use variantSlots directly in the template for classes
    borderRadiusClass() {
      return this.variantSlots.anchor().match(/rounded-\S+/)?.[0] || 'rounded-lg'
    },

    optionStyle () {
      return {
        '--bg-form-color': this.color
      }
    },
    inputStyle () {
      return {
        '--tw-ring-color': this.color
      }
    },
    popoverContentStyle () {
      const widthValue = this.popoverWidth !== null && this.popoverWidth !== undefined
        ? (typeof this.popoverWidth === 'number' ? `${this.popoverWidth}px` : String(this.popoverWidth))
        : 'var(--reka-popper-anchor-width)'
      return { width: widthValue }
    },
    debouncedRemote () {
      if (this.remote) {
        return createDebounced(this.remote, 300)
      }
      return null
    },
    filteredOptions () {
      if (!this.data) return []

      // If not searchable, remote search is used, or term too short/empty, return raw data
      if (!this.searchable || this.remote) {
        return this.data
      }

      const term = this.debouncedTerm
      if (!term || term.length < this.minSearchLength) {
        return this.data
      }

      if (!this.fuse) return this.filterOptionsSimply(term)

      return this.fuse.search(term).map((res) => res.item)
    },
    isSearchable () {
      return this.searchable || this.remote !== null || this.allowCreation
    },
    isEmpty () {
      return this.multiple ? !this.modelValue || this.modelValue.length === 0 : !this.modelValue
    },
    // An empty multi-select answer shows the placeholder, as no answer does
    hasSelection () {
      return Array.isArray(this.modelValue) ? this.modelValue.length > 0 : !!this.modelValue
    },
    selectedCount () {
      if (!this.multiple || !Array.isArray(this.modelValue)) return 0
      return this.modelValue.length
    },
    // Exclusive options, such as "None of the above", are chosen alone, so they never reach the limit
    exclusiveValues () {
      return new Set((this.data || []).filter(item => item?.exclusive).map(item => item[this.emitKey || this.optionKey]))
    },
    maxSelectionReached () {
      if (!this.multiple || !this.maxSelection) return false
      const values = Array.isArray(this.modelValue) ? this.modelValue : []
      return values.filter(value => !this.exclusiveValues.has(value)).length >= this.maxSelection
    },
    disabledOptionsMap () {
      if (!this.data) return {}
      const limited = this.multiple && this.maxSelection

      const map = {}
      for (const item of this.data) {
        // A closed option is greyed out; with a maximum, so are the others once it is reached
        map[item[this.optionKey]] = item.disabled === true
          || (limited && !this.isSelected(item) && !item.exclusive && this.maxSelectionReached)
      }
      return map
    },
    estimatedItemSizePx () {
      switch (this.resolvedSize) {
        case 'xs': return 28
        case 'sm': return 32
        case 'lg': return 52
        case 'md':
        default: return 40
      }
    }
  },
  watch: {
    searchTerm (val) {
      // Remote search path
      if (this.debouncedRemote) {
        if ((this.remote && val) || (val === '' && !this.modelValue) || (val === '' && this.isOpen)) {
          this.debouncedRemote(val)
        }
      } else {
        // Local search path: debounce updates
        if (this.updateDebouncedTerm) this.updateDebouncedTerm(val)
        if (val?.length >= this.minSearchLength) this.ensureFuse()
      }
    },
    data () {
      // Only (re)build fuse when using local search
      if (this.searchable && !this.remote) {
        this.fuse = null
        this.fuseIndex = null
        if (this.debouncedTerm?.length >= this.minSearchLength) this.ensureFuse()
      } else {
        this.fuse = null
        this.fuseIndex = null
      }
    },
    isOpen (val) {
      if (val) {
        this.$nextTick(() => {
          this.setupVirtualizer()
          // Focus the search input or dropdown for keyboard navigation
          if (this.isSearchable && this.$refs.searchInput) {
            this.$refs.searchInput.focus({ preventScroll: true })
          } else {
            this.$refs.listbox?.focus({ preventScroll: true })
          }
        })
      } else {
        // Reset highlighted index when closing
        this.highlightedIndex = -1
      }
    },
    filteredOptions () {
      // Reset highlighted index when options change
      this.highlightedIndex = -1
      if (this.isOpen) {
        this.$nextTick(() => {
          this.setupVirtualizer()
        })
      }
    },
    resolvedSize () {
      if (this.isOpen) {
        this.$nextTick(() => {
          this.setupVirtualizer()
        })
      }
    },
    popoverWidth () {
      if (this.isOpen) {
        this.$nextTick(() => {
          this.setupVirtualizer()
        })
      }
    }
  },
  mounted () {
    this.updateDebouncedTerm = createDebounced((val) => {
      this.debouncedTerm = val
    }, this.searchDebounceMs)
  },
  beforeUnmount () {
    // Clean up virtualizer if it exists
    if (this.virtualizer) {
      this.virtualizer = null
    }
    if (this.updateDebouncedTerm && this.updateDebouncedTerm.clear) {
      this.updateDebouncedTerm.clear()
    }
  },
  methods: {
    optionId(index) {
      return `${this.controlId}-option-${index}`
    },
    filterOptionsSimply (term) {
      const normalizedTerm = String(term).toLocaleLowerCase()
      return this.data.filter((item) => this.searchKeys.some((key) => {
        const value = key.split('.').reduce((current, segment) => current?.[segment], item)
        return String(value ?? '').toLocaleLowerCase().includes(normalizedTerm)
      }))
    },
    ensureFuse () {
      if (
        this.fuse ||
        this.remote ||
        !this.searchable ||
        !Array.isArray(this.data) ||
        this.data.length < this.fuzzySearchThreshold
      ) {
        return Promise.resolve(this.fuse)
      }

      fuseModulePromise ||= import('fuse.js')
      return fuseModulePromise.then(({ default: Fuse }) => {
        if (!this.data?.length) return null

        const options = Object.assign({
          keys: this.searchKeys,
          threshold: 0.3,
          ignoreLocation: true,
          includeScore: false
        }, this.fuseOptions || {})

        try {
          const index = Fuse.createIndex(options.keys, this.data)
          this.fuseIndex = index
          this.fuse = new Fuse(this.data, options, index)
        } catch {
          this.fuse = new Fuse(this.data, options)
          this.fuseIndex = null
        }
        return this.fuse
      })
    },
    setupVirtualizer () {
      const scrollEl = this.$refs.scrollRef
      const previousScrollTop = scrollEl?.scrollTop ?? null

      // Restore scroll position after DOM updates (prevents jump on multi-select)
      const restoreScroll = () => {
        if (previousScrollTop === null) return
        this.$nextTick(() => {
          if (this.$refs.scrollRef) {
            this.$refs.scrollRef.scrollTop = previousScrollTop
          }
        })
      }

      if (!scrollEl || !this.filteredOptions?.length) {
        this.virtualizer = null
        return
      }
      
      // Clean up existing virtualizer
      this.virtualizer = null
      
      // Skip virtualization if list fits in visible height
      const maxVisibleHeight = scrollEl.clientHeight || 0
      const estimatedTotal = this.filteredOptions.length * this.estimatedItemSizePx
      if (maxVisibleHeight && estimatedTotal <= maxVisibleHeight) {
        restoreScroll()
        return
      }

      if (this.filteredOptions.length < this.virtualizationThreshold) {
        restoreScroll()
        return
      }

      virtualizerModulePromise ||= import('@tanstack/vue-virtual')
      virtualizerModulePromise.then(({ useVirtualizer }) => {
        if (!this.isOpen || !this.$refs.scrollRef) return
        this.virtualizer = useVirtualizer({
          count: this.filteredOptions.length,
          getScrollElement: () => this.$refs.scrollRef,
          estimateSize: () => this.estimatedItemSizePx,
          overscan: 5
        })
        restoreScroll()
      })
    },
    isSelected (value) {
      if (!this.modelValue) return false

      if (this.emitKey && value[this.emitKey]) {
        value = value[this.emitKey]
      }

      if (this.multiple) {
        return this.modelValue.includes(value)
      }
      return this.modelValue === value
    },
    onFocus(event) {
      if (this.disabled) return
      this.isFocused = true
      this.$emit('focus', event)
    },

    onBlur(event) {
      if (this.disabled) return
      this.isFocused = false
      this.$emit('blur', event)
    },

    toggleDropdown () {
      if (this.disabled) {
        this.isOpen = false
        return
      }
      
      this.isOpen = !this.isOpen
      
      if (!this.isOpen) {
        this.searchTerm = ''
      }
    },
    select (value) {
      // Check if option is disabled (similar to how we check for input disabled)
      if (this.disabledOptionsMap[value[this.optionKey]]) {
        return
      }

      if (!this.multiple) {
        // Close after select
        this.closeDropdownAndFocusTrigger()
      }

      if (this.emitKey) {
        value = value[this.emitKey]
      }

      if (this.multiple) {
        const emitValue = Array.isArray(this.modelValue) ? [...this.modelValue] : []

        if (this.isSelected(value)) {
          // Only remove if clearable or not the last item
          if (this.clearable || emitValue.length > 1) {
            this.$emit('update:modelValue', emitValue.filter((item) => {
              if (this.emitKey) {
                return item !== value
              }
              return item[this.optionKey] !== value && item[this.optionKey] !== value[this.optionKey]
            }))
          }
          return
        }

        // An exclusive option, such as "None of the above", unticks the other answers, own ones
        // included, and any other answer unticks the exclusive options
        this.$emit('update:modelValue', applyExclusiveOptions(this.modelValue, [...emitValue, value], this.exclusiveValues))
      } else {
        // For single select, only change value if it's different or clearable
        if (this.modelValue !== value || this.clearable) {
          this.$emit('update:modelValue', this.modelValue === value && this.clearable ? null : value)
        }
      }
    },
    clear () {
      this.$refs.trigger?.focus({ preventScroll: true })
      this.$emit('update:modelValue', this.multiple ? [] : null)
    },
    clearSearch () {
      this.searchTerm = ''
      this.$refs.searchInput?.focus({ preventScroll: true })
    },
    closeDropdownAndFocusTrigger () {
      this.isOpen = false
      this.searchTerm = ''
      this.$refs.trigger?.focus({ preventScroll: true })
    },
    actionLabel (action) {
      return this.label ? `${action} — ${this.label}` : action
    },
    createOption (newOption) {
      if (newOption) {
        const newItem = {
          name: newOption,
          value: newOption,
          id: newOption
        }
        this.$emit('update-options', newItem)
        this.select(newItem)
        this.searchTerm = ''
      }
    },
    preventAutoFocusScroll (event) {
      event.preventDefault()
    },
    handleButtonKeydown (event) {
      if (this.disabled) return

      // ArrowDown or ArrowUp: Open dropdown and highlight first/last option
      if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault()
        if (!this.isOpen) {
          this.isOpen = true
          this.$nextTick(() => {
            if (event.key === 'ArrowDown') {
              this.highlightFirst()
            } else {
              this.highlightLast()
            }
            this.scrollToHighlighted()
          })
        }
      }
      
      // Space or Enter: Toggle dropdown
      if (event.key === ' ' || event.key === 'Enter') {
        event.preventDefault()
        this.toggleDropdown()
      }
      
      // Escape: Close dropdown
      if (event.key === 'Escape' && this.isOpen) {
        event.preventDefault()
        this.isOpen = false
      }
    },
    handleSearchKeydown (event) {
      // Handle arrow keys in search input for option navigation
      if (event.key === 'ArrowDown') {
        event.preventDefault()
        if (this.highlightedIndex < 0) {
          this.highlightFirst()
        } else {
          this.highlightNext()
        }
      } else if (event.key === 'ArrowUp') {
        event.preventDefault()
        if (this.highlightedIndex < 0) {
          this.highlightLast()
        } else {
          this.highlightPrevious()
        }
      } else if (event.key === 'Enter') {
        event.preventDefault()
        if (this.highlightedIndex >= 0 && this.filteredOptions[this.highlightedIndex]) {
          const option = this.filteredOptions[this.highlightedIndex]
          if (!this.disabledOptionsMap[option[this.optionKey]]) {
            this.select(option)
          }
        } else if (this.allowCreation && this.searchTerm) {
          // Create new option if allowCreation is enabled
          this.createOption(this.searchTerm)
        }
      } else if (event.key === 'Escape') {
        event.preventDefault()
        if (this.searchTerm) {
          this.searchTerm = ''
        } else {
          this.closeDropdownAndFocusTrigger()
        }
      } else if (event.key === 'Home') {
        // Don't prevent default for Home/End in text input (cursor movement)
        // But highlight first option
        if (event.ctrlKey || event.metaKey) {
          event.preventDefault()
          this.highlightFirst()
          this.scrollToHighlighted()
        }
      } else if (event.key === 'End') {
        if (event.ctrlKey || event.metaKey) {
          event.preventDefault()
          this.highlightLast()
          this.scrollToHighlighted()
        }
      }
    },
    handleDropdownKeydown (event) {
      if (!this.isOpen) return

      switch (event.key) {
        case 'ArrowDown':
          event.preventDefault()
          this.highlightNext()
          break
        case 'ArrowUp':
          event.preventDefault()
          this.highlightPrevious()
          break
        case 'Home':
          event.preventDefault()
          this.highlightFirst()
          this.scrollToHighlighted()
          break
        case 'End':
          event.preventDefault()
          this.highlightLast()
          this.scrollToHighlighted()
          break
        case 'Enter':
        case ' ':
          event.preventDefault()
          if (this.highlightedIndex >= 0) {
            const option = this.filteredOptions[this.highlightedIndex]
            if (option && !this.disabledOptionsMap[option[this.optionKey]]) {
              this.select(option)
            }
          }
          break
        case 'Escape':
          event.preventDefault()
          this.closeDropdownAndFocusTrigger()
          break
        case 'Tab':
          // Allow tab to close dropdown and move focus
          this.isOpen = false
          break
      }
    },
    highlightFirst () {
      this.highlightedIndex = this.filteredOptions.findIndex(option => !this.disabledOptionsMap[option[this.optionKey]])
    },
    highlightLast () {
      this.highlightedIndex = this.filteredOptions.findLastIndex(option => !this.disabledOptionsMap[option[this.optionKey]])
    },
    highlightNext () {
      if (this.filteredOptions.length === 0) return
      
      let nextIndex = this.highlightedIndex + 1
      // Skip disabled options
      while (nextIndex < this.filteredOptions.length) {
        const option = this.filteredOptions[nextIndex]
        if (!this.disabledOptionsMap[option[this.optionKey]]) {
          this.highlightedIndex = nextIndex
          this.scrollToHighlighted()
          return
        }
        nextIndex++
      }
      // If we've reached the end, wrap to beginning
      if (this.highlightedIndex >= this.filteredOptions.length - 1) {
        nextIndex = 0
        while (nextIndex < this.filteredOptions.length) {
          const option = this.filteredOptions[nextIndex]
          if (!this.disabledOptionsMap[option[this.optionKey]]) {
            this.highlightedIndex = nextIndex
            this.scrollToHighlighted()
            return
          }
          nextIndex++
        }
      }
    },
    highlightPrevious () {
      if (this.filteredOptions.length === 0) return
      
      let prevIndex = this.highlightedIndex <= 0 ? this.filteredOptions.length - 1 : this.highlightedIndex - 1
      // Skip disabled options
      while (prevIndex >= 0) {
        const option = this.filteredOptions[prevIndex]
        if (!this.disabledOptionsMap[option[this.optionKey]]) {
          this.highlightedIndex = prevIndex
          this.scrollToHighlighted()
          return
        }
        prevIndex--
      }
      // If we've reached the beginning, wrap to end
      if (prevIndex < 0) {
        prevIndex = this.filteredOptions.length - 1
        while (prevIndex >= 0) {
          const option = this.filteredOptions[prevIndex]
          if (!this.disabledOptionsMap[option[this.optionKey]]) {
            this.highlightedIndex = prevIndex
            this.scrollToHighlighted()
            return
          }
          prevIndex--
        }
      }
    },
    scrollToHighlighted () {
      this.$nextTick(() => {
        const scrollContainer = this.$refs.scrollRef
        if (!scrollContainer) return

        if (this.virtualizer) {
          // For virtualized list, use virtualizer's scrollToIndex
          this.virtualizer.scrollToIndex(this.highlightedIndex, { align: 'center' })
        } else {
          // For non-virtualized list, manually scroll the highlighted element into view
          const options = scrollContainer.querySelectorAll('[role="option"]')
          const highlightedOption = options[this.highlightedIndex]
          if (highlightedOption) {
            const containerTop = scrollContainer.scrollTop
            const containerBottom = containerTop + scrollContainer.clientHeight
            const optionTop = highlightedOption.offsetTop
            const optionBottom = optionTop + highlightedOption.offsetHeight

            if (optionTop < containerTop) {
              scrollContainer.scrollTop = optionTop
            } else if (optionBottom > containerBottom) {
              scrollContainer.scrollTop = optionBottom - scrollContainer.clientHeight
            }
          }
        }
      })
    }
  }
}
</script>
