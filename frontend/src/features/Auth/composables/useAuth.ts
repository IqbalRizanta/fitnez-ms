import { useAuthStore } from '@/features/Auth/stores/authStore'
export function useAuth() {
  return useAuthStore()
}
