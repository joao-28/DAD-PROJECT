const users = new Map()

const normalizeUser = (user) => {
    if (!user || user.id === undefined || user.id === null) {
        return null
    }

    return {
        id: String(user.id),
        name: String(user.name || "Convidado"),
        guest: Boolean(user.guest),
        photo_url: user.photo_url ?? null,
        ratings: user.ratings ?? null,
    }
}

export const addUser = (socket, user) => {
    const normalized = normalizeUser(user)

    if (normalized === null) {
        return null
    }

    users.set(socket.id, normalized)

    return normalized
}

export const removeUser = (socketID) => {
    const user = users.get(socketID)
    users.delete(socketID)

    return user
}

export const getUser = (socketID) => users.get(socketID)

export const getUserCount = () => users.size

/**
 * How many open tabs/devices a player still has. Abandonment only starts when
 * the last socket for that identity disconnects.
 */
export const getUserSocketCount = (playerID) => {
    let count = 0

    for (const user of users.values()) {
        if (user.id === String(playerID)) {
            count++
        }
    }

    return count
}

export const findSocketByPlayerID = (playerID) => {
    for (const [socketID, user] of users.entries()) {
        if (user.id === String(playerID)) {
            return socketID
        }
    }

    return null
}
