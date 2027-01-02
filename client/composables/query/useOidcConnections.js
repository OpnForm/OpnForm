import { useQueryClient, useQuery, useMutation } from '@tanstack/vue-query'
import { oidcApi } from '~/api/oidc'

export function useOidcConnections(workspaceId) {
  const queryClient = useQueryClient()
  const { invalidateFlags } = useFeatureFlags()
  const alert = useAlert()

  // Logout navigates to the sign-in form without reloading the application.
  const refreshLoginFlags = () => invalidateFlags().catch(() => {
    alert.warning('SSO settings saved. Reload the page before signing out.')
  })

  // Resolve workspaceId value (handles both refs and plain values)
  const workspaceIdValue = computed(() => {
    return typeof workspaceId === 'function' ? workspaceId.value : workspaceId?.value ?? workspaceId
  })

  // Queries
  const connections = (options = {}) => {
    return useQuery({
      queryKey: ['oidc-connections', workspaceIdValue],
      queryFn: () => {
        const id = workspaceIdValue.value
        return id 
          ? oidcApi.list(id, options)
          : oidcApi.listGlobal(options)
      },
      enabled: computed(() => !!workspaceIdValue.value || workspaceIdValue.value === null),
      ...options
    })
  }

  const connection = (connectionId, options = {}) => {
    return useQuery({
      queryKey: ['oidc-connections', workspaceIdValue, connectionId],
      queryFn: () => {
        const id = workspaceIdValue.value
        return id
          ? oidcApi.get(id, connectionId)
          : oidcApi.getGlobal(connectionId)
      },
      enabled: computed(() => !!connectionId && (!!workspaceIdValue.value || workspaceIdValue.value === null)),
      ...options
    })
  }

  // Mutations - following useWorkspaces.js pattern
  const create = (options = {}) => {
    return useMutation({
      mutationFn: (data) => {
        const id = workspaceIdValue.value
        return id
          ? oidcApi.create(id, data)
          : oidcApi.createGlobal(data)
      },
      onSuccess: (newConnection) => {
        const queryKey = ['oidc-connections', workspaceIdValue]
        
        // Cache individual connection
        queryClient.setQueryData(['oidc-connections', workspaceIdValue, newConnection.id], newConnection)
        
        // Optimistically update list cache
        queryClient.setQueryData(queryKey, (old) => {
          if (!old) return [newConnection]
          if (!Array.isArray(old)) return old
          return [...old, newConnection]
        })
        return refreshLoginFlags()
      },
      ...options
    })
  }

  const cacheConnection = (updatedConnection, { workspaceId, connectionId }) => {
    const queryKey = ['oidc-connections', workspaceId]
    queryClient.setQueryData([...queryKey, connectionId], updatedConnection)
    queryClient.setQueryData(queryKey, (old) => {
      if (!Array.isArray(old)) return old
      return old.map(conn =>
        conn.id === connectionId ? { ...conn, ...updatedConnection } : conn
      )
    })
    return refreshLoginFlags()
  }

  const domainVerification = () => useMutation({
    mutationFn: ({ workspaceId, connectionId }) => oidcApi.domainVerification(workspaceId, connectionId),
    onSuccess: ({ domain_verified_at }, { workspaceId }) => {
      if (domain_verified_at) {
        queryClient.invalidateQueries({ queryKey: ['oidc-connections', workspaceId] })
        return refreshLoginFlags()
      }
    },
  })

  const verifyDomain = () => useMutation({
    mutationFn: ({ workspaceId, connectionId }) => oidcApi.verifyDomain(workspaceId, connectionId),
    onSuccess: cacheConnection,
  })

  const update = (options = {}) => {
    return useMutation({
      // Keep the target stable across retries and late responses.
      mutationFn: ({ workspaceId, connectionId, ...data }) => {
        // An omitted secret keeps the existing value.
        if (!data.client_secret?.trim()) delete data.client_secret
        return workspaceId
          ? oidcApi.update(workspaceId, connectionId, data)
          : oidcApi.updateGlobal(connectionId, data)
      },
      onSuccess: cacheConnection,
      ...options
    })
  }

  const remove = (options = {}) => {
    return useMutation({
      mutationFn: (connectionId) => {
        const id = workspaceIdValue.value
        return id
          ? oidcApi.delete(id, connectionId)
          : oidcApi.deleteGlobal(connectionId)
      },
      onSuccess: (_, deletedConnectionId) => {
        const queryKey = ['oidc-connections', workspaceIdValue]
        
        // Remove from individual cache
        queryClient.removeQueries({ queryKey: ['oidc-connections', workspaceIdValue, deletedConnectionId] })
        
        // Remove from list cache
        queryClient.setQueryData(queryKey, (old) => {
          if (!Array.isArray(old)) return old
          return old.filter(conn => conn.id !== deletedConnectionId)
        })
        return refreshLoginFlags()
      },
      ...options
    })
  }

  const invalidate = () => {
    queryClient.invalidateQueries({ queryKey: ['oidc-connections', workspaceIdValue] })
  }

  return {
    // Queries
    connections,
    connection,
    
    // Mutations
    create,
    domainVerification,
    verifyDomain,
    update,
    remove,
    
    // Utilities
    invalidate,
  }
}

