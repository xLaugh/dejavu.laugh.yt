// Ce que plusieurs pages partagent.
import { reactive } from 'vue'
import { api } from './api.js'

export const session = reactive({ moi: null, ready: false, loginOpen: false })
// "add" : le bouton « + Ajouter » a été utilisé depuis une autre page.
// "locked" : la liste affichée n'est pas visible, il n'y a rien à chercher.
export const ui = reactive({ search: '', add: false, locked: false })

export async function refreshSession() {
  session.moi = (await api('GET', '/moi')).moi
  session.ready = true
}
