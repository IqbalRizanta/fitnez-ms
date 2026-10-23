import { defineStore } from 'pinia'
import { manualRegistrationApi } from '@/features/Registration/api/manualRegistrationApi'
import type { ProspectiveRegistration } from '@/features/Registration/types/membership'
export const useProspectiveMemberStore = defineStore('prospectiveMembers', {
  state: () => ({
    items: [] as ProspectiveRegistration[],
    loading: false,
    search: '',
    status: 'awaiting_admin_review',
    page: 1,
    perPage: 15,
    lastPage: 1,
    total: 0,
  }),
  actions: {
    async load() {
      this.loading = true
      try {
        const r = await manualRegistrationApi.adminList({
          search: this.search,
          status: this.status,
          page: this.page,
          per_page: this.perPage,
        })
        this.items = r.data.data
        this.page = r.data.current_page
        this.lastPage = r.data.last_page
        this.total = r.data.total
      } finally {
        this.loading = false
      }
    },
    async approve(id: number) {
      try {
        await manualRegistrationApi.approve(id)
        await this.load()
      } catch (e: any) {
        alert(e.response?.data?.message || e.message || 'Failed to approve')
        console.error(e)
      }
    },
    async reject(id: number, reason: string) {
      try {
        await manualRegistrationApi.reject(id, reason)
        await this.load()
      } catch (e: any) {
        alert(e.response?.data?.message || e.message || 'Failed to reject')
        console.error(e)
      }
    },
    setSearch(v: string) {
      this.search = v
      this.page = 1
      this.load()
    },
  },
})
