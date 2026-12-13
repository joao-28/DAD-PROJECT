import guestAvatar from '@/assets/anonymous.jpeg'
import playerAvatar from '@/assets/avatar-player-default.png'

export const GUEST_AVATAR = guestAvatar
export const PLAYER_AVATAR = playerAvatar

export const defaultAvatarFor = ({ guest = false, photo = null } = {}) => {
  return photo || (guest ? GUEST_AVATAR : PLAYER_AVATAR)
}
