import { defineStore } from "pinia"
import clonedeep from "clone-deep"
import { generateUUID } from "~/lib/utils.js"
import blocksTypes from "~/data/blocks_types.json"
import { useAlert } from '~/composables/useAlert'
import { useIsAuthenticated } from '~/composables/useIsAuthenticated.js'

import { FORM_CUSTOM_CODE_REQUIREMENTS, isFormCustomCodeAllowed } from '~/lib/forms/custom-code-eligibility.js'
import { useForm } from '~/composables/useForm'

export const useWorkingFormStore = defineStore("working_form", {
  state: () => ({
    content: null,
    editorWorkspace: null,
    activeTab: 'build',
    
    // Field being edited
    selectedFieldIndex: null,
    selectedFieldTab: 'options',
    showEditFieldSidebar: null,
    showAddFieldSidebar: null,
    blockForm: null,
    draggingNewBlock: false,
    
    // Structure service instance - will be set from useFormManager
    structureService: null,
    
    // Animation state
    sidebarBounce: false,
  }),
  getters: {
    // Get all blocks/properties in the form
    formBlocks() {
      return this.content?.properties || []
    },
    // Whether custom code is allowed for the current form/context
    isCustomCodeAllowed() {
      return isFormCustomCodeAllowed({
        domain: this.content?.custom_domain,
        workspace: this.editorWorkspace,
        selfHosted: useFeatureFlag('self_hosted'),
        selfHostedOptIn: useFeatureFlag('custom_code.enable_self_hosted'),
        customDomainsEnabled: useFeatureFlag('custom_domains'),
      })
    },

    // Get page count using structure service
    simplePageCount() {
      if (!this.structureService) return 1
      return this.structureService.pageCount.value
    },
    
    // Current page index from structure service
    formPageIndex() {
      if (!this.structureService) return 0
      const cp = this.structureService.currentPage
      return (typeof cp === 'number') ? cp : (cp?.value || 0)
    }
  },
  actions: {
    // Unified alert for disallowed custom code
    showCustomCodeDisabledAlert() {
      const selfHosted = !!useFeatureFlag('self_hosted')
      const actions = []
      let message = ''
      if (selfHosted) {
        message = 'Custom code is disabled for safety on self-hosted.'
        if (!useFeatureFlag('branding.hide_docs')) {
          message += ' See technical docs to learn more.'
          actions.push({
            label: 'View docs',
            icon: 'i-heroicons-book-open',
            onclick: () => { if (import.meta.client) window.open('https://docs.opnform.com/deployment/enterprise-features/custom-code', '_blank') }
          })
        }
      } else {
        // Cloud requirements and Crisp help
        message = FORM_CUSTOM_CODE_REQUIREMENTS
        actions.push({
          label: 'Help',
          icon: 'i-heroicons-question-mark-circle',
          onclick: () => { try { useCrisp().openHelpdeskArticle('how-do-i-add-custom-code-to-my-form-1amadj3') } catch { /* noop */ } }
        })
      }
      useAlert().error(message, 10000, { title: 'Custom code disabled', actions })
    },
    set(form) {
      this.content = form
      // Don't reset structure service here - it's externally managed now
    },
    setStructureService(service) {
      this.structureService = service
    },
    setProperties(properties) {
      if (!this.content) return
      this.content.properties = [...properties]
      // No need to reset structure service as it's externally managed
    },
    objectToIndex(field) {
      if (!this.content?.properties) return -1
      if (typeof field === 'object' && field !== null && field.id !== undefined) {
        return this.content.properties.findIndex(
          prop => prop && prop.id === field.id
        )
      }
      if (typeof field === 'number') {
        return field
      }
      return -1
    },
    setEditingField(field) {
      this.selectedFieldIndex = this.objectToIndex(field)
    },
    openSettingsForField(field, triggerBounce = false, targetTab = null) {
      const targetIndex = this.objectToIndex(field)
      const previousIndex = this.selectedFieldIndex

      if (targetTab) {
        this.selectedFieldTab = targetTab
      } else if (targetIndex !== previousIndex || !this.showEditFieldSidebar) {
        this.selectedFieldTab = 'options'
      }
      
      // Check if sidebar is already open for the same field and bounce is requested
      if (triggerBounce && this.showEditFieldSidebar && targetIndex === previousIndex) {
        this.triggerSidebarBounce()
        return
      }
      
      this.selectedFieldIndex = targetIndex
      this.showEditFieldSidebar = true
      this.showAddFieldSidebar = false
      
      if (this.selectedFieldIndex !== -1 && previousIndex !== this.selectedFieldIndex) {
        // Find which page contains the selected field and set to that page
        if (this.structureService) {
          // Skip if the selected field is hidden
          const field = this.content?.properties?.[this.selectedFieldIndex]
          if (field && typeof this.structureService.isFieldHidden === 'function' && this.structureService.isFieldHidden(field)) {
            return
          }
          this.structureService.setPageForField(this.selectedFieldIndex)
        }
      }
    },
    closeEditFieldSidebar() {
      this.showEditFieldSidebar = false
    },
    openAddFieldSidebar(field = null) {
      if (field !== null) {
        this.setEditingField(field)
      } else if (!this.hasSelectedField()) {
        // Nothing selected: the new block goes at the end of the page shown. A selected block
        // stays selected, and the new block goes right after it.
        this.selectedFieldIndex = null
      }
      this.showAddFieldSidebar = true
      this.showEditFieldSidebar = false
    },
    hasSelectedField() {
      const index = this.selectedFieldIndex
      return (this.showEditFieldSidebar || this.showAddFieldSidebar)
        && Number.isInteger(index) && index >= 0 && index < (this.content?.properties?.length ?? 0)
    },
    /**
     * Keeps the selection on the same block after the blocks are reordered, added to or removed,
     * so the highlight and the next added block follow it. When the selected block itself is
     * removed, the selection stays where it was, on the block that took its place.
     */
    keepSelectedField(selected) {
      if (!selected) return
      const index = this.objectToIndex(selected)
      if (index !== -1) {
        this.selectedFieldIndex = index
      } else if (!this.hasSelectedField()) {
        this.selectedFieldIndex = null
        this.closeEditFieldSidebar()
      }
    },
    closeAddFieldSidebar() {
      this.selectedFieldIndex = null
      this.showAddFieldSidebar = false
    },
    closeAllSidebars() {
      this.selectedFieldIndex = null
      this.showEditFieldSidebar = false
      this.showAddFieldSidebar = false
    },
    reset() {
      this.content = null
      this.selectedFieldIndex = null
      this.selectedFieldTab = 'options'
      this.showEditFieldSidebar = false
      this.showAddFieldSidebar = false
      this.blockForm = null
      this.structureService = null
    },

    resetBlockForm() {
      this.blockForm = useForm({
        type: null,
        name: null,
      })
    },

    /**
     * Determine where to insert a new block based on current page index and selection.
     * Uses the FormStructureService if available.
     * @param {number|null} explicitIndex - Optional explicit index to insert at
     * @returns {number} The index where the block should be inserted relative to all properties
     */
    determineInsertIndex(explicitIndex, insertOnSamePage = false) {
      // If we have a structure service, use its method
      if (this.structureService) {
        return this.structureService.determineInsertIndex(
          this.selectedFieldIndex,
          this.formPageIndex,
          explicitIndex,
          insertOnSamePage
        )
      }
      
      // Fallback to old logic
      if (explicitIndex !== null && typeof explicitIndex === 'number') {
        return explicitIndex
      }

      if (this.selectedFieldIndex !== null && this.selectedFieldIndex >= 0) {
        return this.selectedFieldIndex + 1
      }
      
      // Default: end of properties array
      return this.content?.properties?.length || 0
    },

    prefillDefault(data) {
      if (!this.content?.properties) return data

      let baseName = data.name
      let counter = 1
      let uniqueName = data.name
      while (this.content.properties.some(prop => prop && prop.name === uniqueName)) {
        counter++
        uniqueName = `${baseName} ${counter}`
      }
      data.name = uniqueName
      
      if (data.type === "nf-text") {
        data.content = "<p>This is a text block.</p>"
      } else if (data.type === "nf-page-break") {
        data.next_btn_text = null
        data.previous_btn_text = null
      } else if (data.type === "nf-code") {
        data.content =
          '<div class="text-blue-500 italic">This is a code block.</div>'
      } else if (data.type === "signature") {
        data.help = "Draw your signature above"
      }
      return data
    },

    canAddBlock(type) {
      if (type !== 'nf-code' || this.isCustomCodeAllowed) return true
      this.showCustomCodeDisabledAlert()
      return false
    },
    addBlock(type, index = null, openSettings = true) {
      if (!this.blockForm) {
        this.resetBlockForm()
      }
      if (!this.content) return
      
      const originalBlockDefinition = blocksTypes[type]
      const effectiveType = originalBlockDefinition?.actual_input || type
      const effectiveBlockDefinition = blocksTypes[effectiveType]

      // Apply the same custom code eligibility as the form settings
      if (!this.canAddBlock(effectiveType)) return

      if (originalBlockDefinition?.self_hosted !== undefined && !originalBlockDefinition.self_hosted && useFeatureFlag('self_hosted')) {
        useAlert().error(block?.title + ' is not allowed on self hosted. Please use our hosted version.')
        return
      }
      if (originalBlockDefinition?.auth_required && !useIsAuthenticated().isAuthenticated.value) {
        useAlert().error('Please login to add this block.')
        return
      }

      if (originalBlockDefinition?.max_count !== undefined) {
        const currentCount = this.content.properties.filter(prop => prop && prop.type === type).length
        if (currentCount >= originalBlockDefinition.max_count) {
          useAlert().error(`Only ${originalBlockDefinition.max_count} '${originalBlockDefinition.title}' block(s) allowed per form.`)
          return
        }
        openSettings = true 
      }
      
      this.blockForm.type = effectiveType
      this.blockForm.name = originalBlockDefinition?.default_block_name ?? effectiveBlockDefinition?.default_block_name ?? 'New Block'
      const newBlock = this.prefillDefault({ ...this.blockForm.data() })
      newBlock.id = generateUUID()
      newBlock.hidden = false
      newBlock.help_position = "below_input"

      // Apply effective block's default_values (base block defaults)
      if (effectiveBlockDefinition?.default_values) {
        Object.assign(newBlock, effectiveBlockDefinition.default_values)
      }

      // Apply original block's default_values to override effective block defaults when using actual_input
      // (e.g., password secret_input, toggle_switch use_toggle_switch)
      if (originalBlockDefinition?.actual_input && originalBlockDefinition?.default_values) {
        Object.assign(newBlock, originalBlockDefinition.default_values)
      }

      const newFields = clonedeep(this.content.properties || [])
      const insertIndex = Math.max(0, Math.min(this.determineInsertIndex(index, true), newFields.length))
      const selected = this.selectedFieldIdentity()
      newFields.splice(insertIndex, 0, newBlock)
      // Use setProperties to ensure content update triggers computed service update
      this.setProperties(newFields)
      
      if (openSettings) {
        this.openSettingsForField(insertIndex)
      } else {
        this.keepSelectedField(selected)
      }
    },
    addGeneratedFields(fields) {
      if (!this.content) return 0

      const hasCode = fields.some(field => field.type === 'nf-code')
      const allowedFields = hasCode && !this.canAddBlock('nf-code')
        ? fields.filter(field => field.type !== 'nf-code')
        : fields
      if (!allowedFields.length) return 0

      const insertIndex = this.determineInsertIndex(null, true)
      const newFields = clonedeep(this.content.properties || [])
      newFields.splice(insertIndex, 0, ...allowedFields)
      this.setProperties(newFields)
      return allowedFields.length
    },
    removeField(field) {
      this.internalRemoveField(field)
    },
    duplicateField(fieldOrIndex) {
      if (!this.content?.properties) return
      const index = this.objectToIndex(fieldOrIndex)
      if (index === -1) return
      const source = this.content.properties[index]
      if (!source || !this.canAddBlock(source.type)) return
      const fields = clonedeep(this.content.properties)
      const cloned = clonedeep(source)
      cloned.id = generateUUID()
      if (cloned.name) cloned.name = `Copy of ${cloned.name}`
      fields.splice(index + 1, 0, cloned)
      this.setProperties(fields)
      this.openSettingsForField(index + 1)
    },
    internalRemoveField(field) {
      const index = this.objectToIndex(field)

      if (index !== -1 && this.content?.properties) {
        useAlert().success('Ctrl + Z to undo',10000,{
          title: 'Field removed',
          actions: [{
            label: 'Undo',
            icon:"i-material-symbols-undo",
            onclick: () => {
              this.undo()
            }
          }]
        })
        const selected = this.selectedFieldIdentity()
        const newProps = [...this.content.properties]
        newProps.splice(index, 1)
        this.setProperties(newProps)
        this.keepSelectedField(selected)
      }
    },
    /**
     * Selects a block just moved in the list of blocks and shows its page, rather than whichever
     * block took its place. Its settings stay on the same tab when they were open.
     */
    selectMovedField(field, settingsWereOpen = false) {
      const index = this.objectToIndex(field)
      if (index === -1) return
      const tab = settingsWereOpen ? this.selectedFieldTab : null
      this.selectedFieldIndex = null
      this.openSettingsForField(index, false, tab)
    },
    selectedFieldIdentity() {
      if (!this.hasSelectedField()) return null
      const field = this.content.properties[this.selectedFieldIndex]
      return field?.id ? { id: field.id } : null
    },
    moveField(oldIndex, newIndex) {
      if (!this.content?.properties || oldIndex === newIndex) return
      
      const newFields = clonedeep(this.content.properties)
      if (oldIndex < 0 || oldIndex >= newFields.length) return
      
      const field = newFields.splice(oldIndex, 1)[0]
      
      const validNewIndex = Math.max(0, Math.min(newIndex, newFields.length))
      
      const selected = this.selectedFieldIdentity()
      newFields.splice(validNewIndex, 0, field)
      this.setProperties(newFields)
      this.keepSelectedField(selected)
    },
    
    // Trigger sidebar bounce animation
    triggerSidebarBounce() {
      this.sidebarBounce = true
      // Reset after animation duration
      setTimeout(() => {
        this.sidebarBounce = false
      }, 600)
    }
  },
  history: {
    ignoreKeys: ['structureService', 'blockForm']
  }
})
