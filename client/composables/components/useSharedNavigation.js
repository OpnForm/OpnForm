import opnformConfig from "~/opnform.config.js"

export const useSharedNavigation = () => {
  const appStore = useAppStore()
  const crisp = useCrisp()
  const { branding } = useInstanceBranding()
  const authStore = useAuthStore()
  const requested = useState('featurebase-requested-widget', () => null)
  const isSelfHosted = computed(() => useFeatureFlag('self_hosted'))

  function widgetAction(widget, link) {
    if (!appStore.featureBaseEnabled || authStore.isImpersonating) return { to: link, target: '_blank' }
    return { onClick: () => { requested.value = widget } }
  }

  // Check for new changes in changelog
  const hasNewChanges = computed(() => {
    if (import.meta.server || !window.Featurebase || !appStore.featureBaseEnabled) return false
    return window.Featurebase("unviewed_changelog_count") > 0
  })

  // Default button configuration
  const defaultButtonProps = {
    variant: 'ghost',
    activeVariant: 'soft', 
    color: 'neutral',
    block: true,
  }

  // Helper function to apply defaults to navigation items
  const createNavItem = (item) => {
    const baseItem = {
      ...defaultButtonProps,
      ...item
    }
    
    // Add custom classes to darken ghost/soft variants for better visibility on neutral-100 background
    const customClasses = ['group']
    
    // For ghost variant (default), darken hover state
    if (baseItem.variant === 'ghost' && baseItem.color === 'neutral') {
      customClasses.push('hover:bg-neutral-200/80')
      baseItem.ui = {
        ...baseItem.ui,
        leadingIcon: 'text-neutral-400 group-hover:text-neutral-500'
      }
    }
    
    // For soft variant (active state), darken background
    if (baseItem.active && baseItem.activeVariant === 'soft' && baseItem.color === 'neutral') {
      customClasses.push('bg-neutral-200/90 text-neutral-800')
    }
    
    // For primary color buttons, ensure good contrast
    if (baseItem.color === 'primary') {
      if (baseItem.variant === 'ghost') {
        customClasses.push('hover:bg-primary-100/80')
      }
      if (baseItem.active && baseItem.activeVariant === 'soft') {
        customClasses.push('data-[active=true]:bg-primary-100/90')
      }
    }
    
    return {
      ...baseItem,
      class: customClasses.length > 0 ? customClasses.join(' ') : undefined
    }
  }

  // Shared navigation sections (Product and Help)
  const sharedNavigationSections = computed(() => [
    // Product section
    ...(branding.value.hide_community ? [] : [{
      name: 'Product',
      items: [
        // What's new - only show if feature base enabled
        ...(appStore.featureBaseEnabled ? [createNavItem({
          label: "What's new",
          icon: 'i-heroicons-megaphone',
          color: hasNewChanges.value ? 'primary' : 'neutral',
          trailingIcon: hasNewChanges.value ? 'i-heroicons-sparkles-solid' : undefined,
          ui: {
            trailingIcon: 'text-blue-500'
          },
          ...widgetAction('changelog', opnformConfig.links.changelog_url)
        })] : []),
        createNavItem({
          label: 'Roadmap',
          icon: 'i-heroicons-map',
          to: opnformConfig.links.roadmap,
          target: '_blank'
        }),
        createNavItem({
          label: 'Feature Requests',
          icon: 'i-heroicons-light-bulb',
          ...widgetAction('feature', opnformConfig.links.feature_requests)
        })
      ]
    }]),
    // Help section
    {
      name: 'Help',
      items: [
        ...(branding.value.support_url || !branding.value.hide_docs ? [createNavItem({
          label: branding.value.support_url ? 'Support' : 'Help Center',
          icon: 'i-heroicons-question-mark-circle',
          to: branding.value.support_url || opnformConfig.links.help_url,
          target: '_blank'
        })] : []),
        ...(!branding.value.hide_docs ? [createNavItem({
          label: 'API Docs',
          icon: 'i-heroicons-code-bracket',
          to: opnformConfig.links.api_docs,
          target: '_blank'
        })] : []),
        ...(isSelfHosted.value || !crisp ? [] : [createNavItem({
          label: 'Contact Support',
          icon: 'i-heroicons-chat-bubble-left-right',
          onClick: () => crisp.openChat()
        })])
      ]
    }
  ].filter(section => section.items.length))

  return {
    sharedNavigationSections,
    createNavItem,
    defaultButtonProps
  }
}
