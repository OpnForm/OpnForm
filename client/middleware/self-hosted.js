export default defineNuxtRouteMiddleware((to) => {
    if (useFeatureFlag('self_hosted')) {
        const routeName = String(to.name).split('___')[0]
        if (routeName === 'register' && to.query?.email && to.query?.invite_token) {
            return
        }
        if (routeName === 'ai-form-builder' && useFeatureFlag('ai_features')) {
            return
        }
        return navigateTo('/')
    }
})
