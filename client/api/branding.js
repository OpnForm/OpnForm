import { apiService } from './base'

export const brandingApi = {
  get: () => apiService.get('/settings/branding'),
  update: settings => apiService.put('/settings/branding', settings),
}
