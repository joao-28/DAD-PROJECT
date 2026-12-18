import guestAvatar from '@/assets/anonymous.jpeg'
import playerAvatar from '@/assets/avatar-player-default.png'
import adminAvatar from '@/assets/admin.webp'

export const GUEST_AVATAR = guestAvatar
export const PLAYER_AVATAR = playerAvatar
export const ADMIN_AVATAR = adminAvatar

export const defaultAvatarFor = ({ guest = false, admin = false, photo = null } = {}) => {
  if (photo) return photo
  if (admin) return ADMIN_AVATAR

  return guest ? GUEST_AVATAR : PLAYER_AVATAR
}
