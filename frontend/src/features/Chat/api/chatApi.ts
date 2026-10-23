import { http } from '@/shared/api/http'

export type ChatContact = {
  id: number
  name: string
  img: string | null
  role: string
  unread_count?: number
}

export type ChatMsg = {
  id: number
  sender_id: number
  receiver_id: number
  message: string
  created_at: string
  sender_name: string
  is_read: boolean
  isMe: boolean
  file_url?: string | null
  file_name?: string | null
  file_size?: number | null
}

export type ChatMessagesResponse = {
  data: ChatMsg[]
  has_more: boolean
  oldest_id: number | null
}

export const chatApi = {
  contacts() {
    return http.get<ChatContact[]>('/chat/contacts')
  },

  messages(contactId: number, before?: number) {
    let url = `/chat/messages?contact_id=${contactId}`
    if (before) url += `&before=${before}`
    return http.get<ChatMessagesResponse>(url)
  },

  send(receiverId: number, message: string, file?: File) {
    if (file) {
      const form = new FormData()
      form.append('receiver_id', String(receiverId))
      form.append('message', message)
      form.append('file', file)
      return http.post<ChatMsg>('/chat/messages', form)
    }
    return http.post<ChatMsg>('/chat/messages', { receiver_id: receiverId, message })
  },
}

export function chatAttachmentUrl(fileUrl: string): string {
  if (!fileUrl) return ''

  // Never append bearer token to external origins
  const isRelative = fileUrl.startsWith('/')
  const isSameOrigin = typeof window !== 'undefined' && fileUrl.startsWith(window.location.origin)
  const isApiBase = http.baseUrl.startsWith('http') && fileUrl.startsWith(http.baseUrl)

  if (!isRelative && !isSameOrigin && !isApiBase) {
    return fileUrl
  }

  const token = http.token()
  const separator = fileUrl.includes('?') ? '&' : '?'

  return token ? `${fileUrl}${separator}token=${encodeURIComponent(token)}` : fileUrl
}
