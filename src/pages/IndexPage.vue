<template>
  <q-page class="production-page">
    <section v-if="!session.token" class="login-wrap">
      <div class="login-panel">
        <div>
          <img class="brand-logo" src="img/logo.png" alt="Hipoly" />
          <p class="app-kicker">Hipoly Produccion</p>
        </div>

        <div v-if="!showPinPad" class="login-form">
          <q-btn
            class="touch-btn"
            color="primary"
            unelevated
            size="lg"
            icon="login"
            label="Ingresar"
            @click="showPinPad = true"
          />
        </div>

        <q-form v-else class="login-form" @submit.prevent="login">
          <q-input
            v-model="loginForm.password"
            filled
            label="Contrasena"
            type="password"
            autocomplete="current-password"
            readonly
            :disable="loading"
            input-class="touch-input"
          >
            <template #prepend>
              <q-icon name="lock" />
            </template>
          </q-input>

          <div class="keypad">
            <q-btn
              v-for="number in keypadNumbers"
              :key="number"
              unelevated
              color="white"
              text-color="primary"
              :label="number"
              @click="appendPassword(number)"
            />
            <q-btn
              unelevated
              color="grey-3"
              text-color="dark"
              icon="backspace"
              @click="removePassword"
            >
              <q-tooltip>Borrar ultimo</q-tooltip>
            </q-btn>
            <q-btn
              unelevated
              color="white"
              text-color="primary"
              label="0"
              @click="appendPassword(0)"
            />
            <q-btn unelevated color="grey-3" text-color="dark" icon="close" @click="clearPassword">
              <q-tooltip>Limpiar</q-tooltip>
            </q-btn>
          </div>

          <q-btn
            class="touch-btn"
            color="primary"
            unelevated
            size="lg"
            type="submit"
            icon="login"
            label="Entrar"
            :loading="loading"
          />
        </q-form>
      </div>
    </section>

    <section v-else class="app-shell">
      <header class="topbar">
        <div>
          <h1>Bobinas producción</h1>
        </div>
        <div class="topbar-actions">
          <q-chip square color="white" text-color="primary" icon="badge">
            {{ session.nombre }}
          </q-chip>
          <q-btn flat round color="white" icon="logout" @click="logout">
            <q-tooltip>Salir</q-tooltip>
          </q-btn>
        </div>
      </header>

      <main class="content-grid">
        <section class="work-panel">
          <q-tabs
            v-model="tab"
            class="mode-tabs"
            active-color="primary"
            indicator-color="primary"
            align="justify"
            dense
          >
            <q-tab name="materia" icon="factory" label="Materia prima" />
            <q-tab name="crear" icon="add_circle" label="Crear bobina" />
            <q-tab name="usar" icon="inventory_2" label="Usar bobina" />
          </q-tabs>

          <q-tab-panels v-model="tab" animated class="panel-body">
            <q-tab-panel name="crear">
              <q-form class="form-grid" @submit.prevent="createRoll">
                <q-banner v-if="editingRollId" class="edit-banner full-span" rounded>
                  Editando bobina #{{ editingRollId }}
                  <q-btn flat dense icon="close" label="Cancelar" @click="cancelRollEdit" />
                </q-banner>

                <q-input
                  v-model.trim="createForm.num_soporte"
                  :class="numericFieldClass('create', 'num_soporte')"
                  filled
                  label="Num de soporte"
                  readonly
                  :disable="saving"
                  @focus="openNumericKeypad('create', 'num_soporte', 'Num de soporte')"
                  @click="openNumericKeypad('create', 'num_soporte', 'Num de soporte')"
                >
                  <template #prepend><q-icon name="qr_code_2" /></template>
                </q-input>
                <q-input
                  v-model.trim="createForm.calibre_laminado"
                  :class="numericFieldClass('create', 'calibre_laminado')"
                  filled
                  label="Calibre de laminado"
                  readonly
                  :disable="saving"
                  @focus="
                    openNumericKeypad('create', 'calibre_laminado', 'Calibre de laminado', true)
                  "
                  @click="
                    openNumericKeypad('create', 'calibre_laminado', 'Calibre de laminado', true)
                  "
                >
                  <template #prepend><q-icon name="straighten" /></template>
                </q-input>
                <q-input
                  v-model.trim="createForm.metros_producidos"
                  :class="numericFieldClass('create', 'metros_producidos')"
                  filled
                  label="Metros producidos"
                  readonly
                  :disable="saving"
                  @focus="
                    openNumericKeypad('create', 'metros_producidos', 'Metros producidos', true)
                  "
                  @click="
                    openNumericKeypad('create', 'metros_producidos', 'Metros producidos', true)
                  "
                >
                  <template #prepend><q-icon name="timeline" /></template>
                </q-input>
                <q-input
                  v-model.trim="createForm.peso"
                  :class="numericFieldClass('create', 'peso')"
                  filled
                  label="Peso"
                  readonly
                  :disable="saving"
                  @focus="openNumericKeypad('create', 'peso', 'Peso', true)"
                  @click="openNumericKeypad('create', 'peso', 'Peso', true)"
                >
                  <template #prepend><q-icon name="scale" /></template>
                </q-input>
                <q-select
                  v-model="createForm.turno"
                  filled
                  label="Turno"
                  :options="turnos"
                  :disable="saving"
                />
                <q-select
                  v-model="createForm.production_line"
                  filled
                  label="Linea de extrusora"
                  :options="productionLines"
                  option-label="name"
                  option-value="id"
                  :loading="refreshing"
                  :disable="saving"
                >
                  <template #prepend><q-icon name="settings_input_component" /></template>
                </q-select>
                <q-btn
                  class="touch-btn full-span"
                  color="positive"
                  unelevated
                  size="lg"
                  type="submit"
                  :icon="editingRollId ? 'edit' : 'add'"
                  :label="editingRollId ? 'Actualizar bobina' : 'Guardar bobina producida'"
                  :loading="saving"
                  :disable="saving"
                />
              </q-form>
            </q-tab-panel>

            <q-tab-panel name="usar">
              <div class="use-flow">
                <div class="roll-card-grid">
                  <button
                    v-for="roll in availableRolls"
                    :key="roll.id"
                    type="button"
                    class="roll-card"
                    :class="{ 'is-selected': useForm.bobina?.id === roll.id }"
                    :disabled="saving"
                    @click="selectRoll(roll)"
                  >
                    <span class="roll-card-kicker">Soporte</span>
                    <strong>{{ roll.codigo }}</strong>
                    <span>{{ formatKg(roll.peso_inicial) }} kg</span>
                    <small>
                      {{ roll.production_line_name || 'Sin extrusora' }} · Turno
                      {{ roll.turno || '0' }}
                    </small>
                  </button>
                </div>

                <q-banner v-if="!availableRolls.length" class="empty-state" rounded>
                  No hay bobinas disponibles.
                </q-banner>

                <q-form v-if="useForm.bobina" class="send-form" @submit.prevent="useRoll">
                  <div class="selected-roll">
                    <div>
                      <span>Bobina seleccionada</span>
                      <strong>Soporte {{ useForm.bobina.codigo }}</strong>
                    </div>
                    <q-btn
                      class="close-selection-btn"
                      flat
                      round
                      icon="close"
                      @click="clearSelectedRoll"
                    >
                      <q-tooltip>Cancelar seleccion</q-tooltip>
                    </q-btn>
                  </div>

                  <q-select
                    v-model="useForm.thermoforming_line"
                    filled
                    label="Mandar a termoformadora"
                    :options="thermoformingLines"
                    option-label="name"
                    option-value="id"
                    :loading="refreshing"
                    :disable="saving"
                  >
                    <template #prepend><q-icon name="precision_manufacturing" /></template>
                  </q-select>

                  <q-btn
                    class="touch-btn"
                    color="warning"
                    text-color="black"
                    unelevated
                    size="lg"
                    type="submit"
                    icon="send"
                    label="Mandar bobina"
                    :loading="saving"
                  />
                </q-form>
              </div>
            </q-tab-panel>

            <q-tab-panel name="materia">
              <q-form class="form-grid" @submit.prevent="saveRawMaterialLoad">
                <q-banner v-if="editingRawMaterialLoadId" class="edit-banner full-span" rounded>
                  Editando carga #{{ editingRawMaterialLoadId }}
                  <q-btn flat dense icon="close" label="Cancelar" @click="cancelRawMaterialEdit" />
                </q-banner>

                <q-select
                  v-model="rawMaterialForm.raw_material"
                  filled
                  label="Materia prima"
                  :options="rawMaterials"
                  option-label="name"
                  option-value="id"
                  :loading="refreshing"
                  :disable="saving"
                >
                  <template #prepend><q-icon name="category" /></template>
                </q-select>

                <q-input
                  v-model.trim="rawMaterialForm.peso"
                  :class="numericFieldClass('raw', 'peso')"
                  filled
                  label="Peso kg"
                  readonly
                  :disable="saving"
                  @focus="openNumericKeypad('raw', 'peso', 'Peso kg', true)"
                  @click="openNumericKeypad('raw', 'peso', 'Peso kg', true)"
                >
                  <template #prepend><q-icon name="scale" /></template>
                </q-input>

                <q-select
                  v-model="rawMaterialForm.production_line"
                  filled
                  label="Linea de extrusora"
                  :options="productionLines"
                  option-label="name"
                  option-value="id"
                  :loading="refreshing"
                  :disable="saving"
                >
                  <template #prepend><q-icon name="settings_input_component" /></template>
                </q-select>

                <q-select
                  v-model="rawMaterialForm.turno"
                  filled
                  label="Turno"
                  :options="turnos"
                  :disable="saving"
                />

                <q-btn
                  class="touch-btn full-span"
                  color="primary"
                  unelevated
                  size="lg"
                  type="submit"
                  :icon="editingRawMaterialLoadId ? 'edit' : 'save'"
                  :label="
                    editingRawMaterialLoadId
                      ? 'Actualizar carga de materia prima'
                      : 'Guardar carga de materia prima'
                  "
                  :loading="saving"
                  :disable="saving"
                />
              </q-form>
            </q-tab-panel>
          </q-tab-panels>
        </section>

        <aside class="summary-panel">
          <div v-if="activeNumeric.field" class="side-keypad">
            <div class="numeric-pad-head">
              <div>
                <span>Capturando</span>
                <strong>{{ activeNumeric.label }}</strong>
              </div>
              <q-btn flat round icon="keyboard_hide" @click="closeNumericKeypad">
                <q-tooltip>Ocultar teclado</q-tooltip>
              </q-btn>
            </div>
            <div class="active-value">{{ activeNumericValue || '0' }}</div>
            <div class="keypad">
              <q-btn
                v-for="number in keypadNumbers"
                :key="`side-${number}`"
                unelevated
                color="white"
                text-color="primary"
                :label="number"
                @click="appendNumericValue(number)"
              />
              <q-btn
                unelevated
                color="white"
                text-color="primary"
                label="."
                :disable="!activeNumeric.decimal"
                @click="appendNumericValue('.')"
              />
              <q-btn
                unelevated
                color="white"
                text-color="primary"
                label="0"
                @click="appendNumericValue(0)"
              />
              <q-btn
                unelevated
                color="grey-3"
                text-color="dark"
                icon="backspace"
                @click="removeNumericValue"
              >
                <q-tooltip>Borrar ultimo</q-tooltip>
              </q-btn>
            </div>
          </div>

          <div v-else class="summary-content">
            <div class="stat-grid">
              <div class="stat-box">
                <span>Bobinas activas</span>
                <strong>{{ stats.activas }}</strong>
              </div>
              <div class="stat-box">
                <span>Kg disponibles</span>
                <strong>{{ formatKg(stats.kg_disponibles) }}</strong>
              </div>
            </div>

            <div class="list-head">
              <h2>{{ tab === 'materia' ? 'Cargas recientes' : 'Recientes' }}</h2>
              <q-btn
                flat
                round
                icon="refresh"
                color="primary"
                :loading="refreshing"
                @click="loadDashboard"
              >
                <q-tooltip>Actualizar</q-tooltip>
              </q-btn>
            </div>

            <div v-if="tab === 'materia'" class="recent-scroll">
              <q-list separator class="roll-list">
                <q-item v-for="load in recentRawMaterialLoads" :key="load.id" class="roll-item">
                  <q-item-section>
                    <q-item-label class="roll-code">{{ load.raw_material_name }}</q-item-label>
                    <q-item-label caption>
                      {{ load.production_line_name || 'Sin linea' }} - Turno
                      {{ load.turno || '0' }} - {{ formatDateTime(load.creada_en) }}
                    </q-item-label>
                  </q-item-section>
                  <q-item-section side>
                    <div class="raw-load-actions">
                      <q-badge color="primary" text-color="white" class="status-badge">
                        <q-icon name="inventory_2" size="16px" class="q-mr-xs" />
                        {{ formatKg(load.peso) }} kg
                      </q-badge>
                      <q-btn
                        dense
                        flat
                        round
                        color="primary"
                        icon="edit"
                        @click="editRawMaterialLoad(load)"
                      >
                        <q-tooltip>Editar carga</q-tooltip>
                      </q-btn>
                    </div>
                  </q-item-section>
                </q-item>
              </q-list>
            </div>

            <div v-else class="recent-scroll">
              <q-list separator class="roll-list">
                <q-item v-for="roll in recentRolls" :key="roll.id" class="roll-item">
                  <q-item-section>
                    <q-item-label class="roll-code">{{ roll.codigo }}</q-item-label>
                    <q-item-label caption>
                      Calibre {{ roll.calibre || '0' }} - {{ formatKg(roll.metros_producidos) }} m -
                      Turno {{ roll.turno || '0' }} -
                      {{ roll.production_line_name || 'Sin linea' }}
                      <template v-if="roll.termoformadora_line_name">
                        - Uso {{ roll.termoformadora_line_name }} {{ roll.fecha_uso || '' }}
                      </template>
                    </q-item-label>
                  </q-item-section>
                  <q-item-section side>
                    <div class="raw-load-actions">
                      <q-badge
                        :color="roll.estado === 'activa' ? 'positive' : 'deep-orange'"
                        text-color="white"
                        class="status-badge"
                      >
                        <q-icon
                          :name="roll.estado === 'activa' ? 'scale' : 'check_circle'"
                          size="16px"
                          class="q-mr-xs"
                        />
                        {{
                          roll.estado === 'activa' ? `${formatKg(roll.peso_inicial)} kg` : 'USADA'
                        }}
                      </q-badge>
                      <q-btn
                        dense
                        flat
                        round
                        color="primary"
                        icon="edit"
                        @click="editRoll(roll)"
                      >
                        <q-tooltip>Editar bobina</q-tooltip>
                      </q-btn>
                    </div>
                  </q-item-section>
                </q-item>
              </q-list>
            </div>
          </div>
        </aside>
      </main>
    </section>

    <q-dialog v-model="usedRollDialog">
      <q-card class="used-roll-dialog">
        <q-card-section class="selected-roll">
          <div>
            <span>Bobina usada</span>
            <strong>Soporte {{ editingUsedRoll?.codigo }}</strong>
          </div>
          <q-btn flat round icon="close" @click="cancelUsedRollEdit">
            <q-tooltip>Cancelar</q-tooltip>
          </q-btn>
        </q-card-section>

        <q-card-section>
          <q-select
            v-model="usedRollForm.thermoforming_line"
            filled
            label="Termoformadora"
            :options="thermoformingLines"
            option-label="name"
            option-value="id"
            :disable="saving"
          >
            <template #prepend><q-icon name="precision_manufacturing" /></template>
          </q-select>
        </q-card-section>

        <q-card-actions align="right">
          <q-btn flat label="Cancelar" @click="cancelUsedRollEdit" />
          <q-btn
            unelevated
            color="primary"
            icon="save"
            label="Actualizar"
            :loading="saving"
            :disable="saving"
            @click="updateUsedRollThermoformingLine"
          />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useQuasar } from 'quasar'

const $q = useQuasar()
const API_URL = 'api/index.php'
const turnos = ['Diurno', 'Nocturno']
const loading = ref(false)
const saving = ref(false)
const refreshing = ref(false)
const showPinPad = ref(false)
const tab = ref('materia')
const rolls = ref([])
const rawMaterialLoads = ref([])
const productionLines = ref([])
const thermoformingLines = ref([])
const rawMaterials = ref([])
const editingRawMaterialLoadId = ref(null)
const editingRollId = ref(null)
const usedRollDialog = ref(false)
const editingUsedRoll = ref(null)
const stats = reactive({ activas: 0, kg_disponibles: 0 })
const keypadNumbers = [1, 2, 3, 4, 5, 6, 7, 8, 9]
const activeNumeric = reactive({ form: '', field: '', label: '', decimal: false })

const session = reactive({
  token: localStorage.getItem('hipoly_token') || '',
  nombre: localStorage.getItem('hipoly_nombre') || '',
})

const loginForm = reactive({ password: '' })
const createForm = reactive({
  num_soporte: '',
  calibre_laminado: '',
  metros_producidos: '',
  peso: '',
  turno: null,
  production_line: null,
})
const rawMaterialForm = reactive({
  raw_material: null,
  peso: '',
  production_line: null,
  turno: null,
})
const useForm = reactive({
  bobina: null,
  thermoforming_line: null,
})
const usedRollForm = reactive({
  thermoforming_line: null,
})

const recentRolls = computed(() => rolls.value)
const recentRawMaterialLoads = computed(() => rawMaterialLoads.value)
const activeNumericValue = computed(() => {
  const target = numericTarget()
  if (!target || !activeNumeric.field) return ''
  return String(target[activeNumeric.field] ?? '')
})
const availableRolls = computed(() => rolls.value.filter((roll) => roll.estado === 'activa'))

function notify(type, message) {
  $q.notify({ type, message, position: 'top', timeout: 2200 })
}

async function api(action, options = {}) {
  const response = await fetch(`${API_URL}?action=${action}`, {
    method: options.method || 'GET',
    headers: {
      'Content-Type': 'application/json',
      ...(session.token
        ? { Authorization: `Bearer ${session.token}`, 'X-Session-Token': session.token }
        : {}),
    },
    body: options.body ? JSON.stringify(options.body) : undefined,
  })
  const data = await response.json().catch(() => ({}))

  if (!response.ok || data.ok === false) {
    throw new Error(data.message || 'No se pudo completar la solicitud')
  }

  return data
}

async function login() {
  loading.value = true
  try {
    const data = await api('login', { method: 'POST', body: loginForm })
    session.token = data.token
    session.nombre = data.user.nombre
    localStorage.setItem('hipoly_token', data.token)
    localStorage.setItem('hipoly_nombre', data.user.nombre)
    loginForm.password = ''
    notify('positive', `Bienvenido, ${data.user.nombre}`)
    await loadDashboard()
  } catch (error) {
    notify('negative', error.message)
  } finally {
    loading.value = false
  }
}

function logout() {
  session.token = ''
  session.nombre = ''
  localStorage.removeItem('hipoly_token')
  localStorage.removeItem('hipoly_nombre')
  showPinPad.value = false
  loginForm.password = ''
}

function appendPassword(number) {
  loginForm.password = `${loginForm.password}${number}`
}

function removePassword() {
  loginForm.password = loginForm.password.slice(0, -1)
}

function clearPassword() {
  loginForm.password = ''
}

function openNumericKeypad(form, field, label, decimal = false) {
  Object.assign(activeNumeric, { form, field, label, decimal })
}

function numericFieldClass(form, field) {
  return {
    'is-numeric-active': activeNumeric.form === form && activeNumeric.field === field,
  }
}

function closeNumericKeypad() {
  Object.assign(activeNumeric, { form: '', field: '', label: '', decimal: false })
}

function numericTarget() {
  if (activeNumeric.form === 'create') return createForm
  if (activeNumeric.form === 'raw') return rawMaterialForm
  return null
}

function appendNumericValue(value) {
  const target = numericTarget()
  if (!target || !activeNumeric.field) return

  const next = String(value)
  const current = String(target[activeNumeric.field] ?? '')

  if (next === '.') {
    if (!activeNumeric.decimal || current.includes('.')) return
    target[activeNumeric.field] = current === '' ? '0.' : `${current}.`
    return
  }

  target[activeNumeric.field] = `${current}${next}`
}

function removeNumericValue() {
  const target = numericTarget()
  if (!target || !activeNumeric.field) return
  target[activeNumeric.field] = String(target[activeNumeric.field] ?? '').slice(0, -1)
}

async function loadDashboard() {
  refreshing.value = true
  try {
    const data = await api('dashboard')
    rolls.value = data.bobinas
    rawMaterialLoads.value = data.raw_material_loads
    productionLines.value = data.production_lines
    thermoformingLines.value = data.thermoforming_lines
    rawMaterials.value = data.raw_materials
    stats.activas = data.stats.activas
    stats.kg_disponibles = data.stats.kg_disponibles
  } catch (error) {
    notify('negative', error.message)
    if (error.message.includes('Sesion')) logout()
  } finally {
    refreshing.value = false
  }
}

async function createRoll() {
  if (saving.value) return

  saving.value = true
  try {
    await api(editingRollId.value ? 'bobinas.actualizar' : 'bobinas.crear', {
      method: 'POST',
      body: {
        id: editingRollId.value,
        ...createForm,
        production_line_id: createForm.production_line?.id,
      },
    })
    notify('positive', editingRollId.value ? 'Bobina actualizada' : 'Bobina guardada')
    Object.assign(createForm, {
      num_soporte: '',
      calibre_laminado: '',
      metros_producidos: '',
      peso: '',
      turno: createForm.turno,
      production_line: createForm.production_line,
    })
    editingRollId.value = null
    closeNumericKeypad()
    await loadDashboard()
  } catch (error) {
    notify('negative', error.message)
  } finally {
    saving.value = false
  }
}

function editRoll(roll) {
  if (roll.estado !== 'activa') {
    editUsedRollThermoformingLine(roll)
    return
  }

  tab.value = 'crear'
  editingRollId.value = roll.id
  Object.assign(createForm, {
    num_soporte: String(roll.codigo ?? ''),
    calibre_laminado: String(roll.calibre ?? ''),
    metros_producidos: String(roll.metros_producidos ?? ''),
    peso: String(roll.peso_inicial ?? ''),
    turno: roll.turno,
    production_line:
      productionLines.value.find((line) => line.id === roll.production_line_id) || {
        id: roll.production_line_id,
        name: roll.production_line_name,
      },
  })
  openNumericKeypad('create', 'num_soporte', 'Num de soporte')
}

function editUsedRollThermoformingLine(roll) {
  editingUsedRoll.value = roll
  usedRollForm.thermoforming_line =
    thermoformingLines.value.find((line) => line.id === roll.termoformadora_line_id) || null
  usedRollDialog.value = true
  closeNumericKeypad()
}

function cancelUsedRollEdit() {
  usedRollDialog.value = false
  editingUsedRoll.value = null
  usedRollForm.thermoforming_line = null
}

async function updateUsedRollThermoformingLine() {
  if (saving.value) return

  saving.value = true
  try {
    await api('bobinas.actualizar_termoformadora', {
      method: 'POST',
      body: {
        id: editingUsedRoll.value?.id,
        termoformadora_line_id: usedRollForm.thermoforming_line?.id,
      },
    })
    notify('positive', 'Termoformadora actualizada')
    cancelUsedRollEdit()
    await loadDashboard()
  } catch (error) {
    notify('negative', error.message)
  } finally {
    saving.value = false
  }
}

function cancelRollEdit() {
  editingRollId.value = null
  Object.assign(createForm, {
    num_soporte: '',
    calibre_laminado: '',
    metros_producidos: '',
    peso: '',
    turno: null,
    production_line: null,
  })
  closeNumericKeypad()
}

async function saveRawMaterialLoad() {
  if (saving.value) return

  saving.value = true
  try {
    await api(editingRawMaterialLoadId.value ? 'materia_prima.actualizar' : 'materia_prima.crear', {
      method: 'POST',
      body: {
        id: editingRawMaterialLoadId.value,
        ...rawMaterialForm,
        raw_material_id: rawMaterialForm.raw_material?.id,
        production_line_id: rawMaterialForm.production_line?.id,
      },
    })
    notify('positive', editingRawMaterialLoadId.value ? 'Carga actualizada' : 'Carga guardada')
    Object.assign(rawMaterialForm, {
      raw_material: null,
      peso: '',
      production_line: rawMaterialForm.production_line,
      turno: rawMaterialForm.turno,
    })
    editingRawMaterialLoadId.value = null
    closeNumericKeypad()
    await loadDashboard()
  } catch (error) {
    notify('negative', error.message)
  } finally {
    saving.value = false
  }
}

function editRawMaterialLoad(load) {
  tab.value = 'materia'
  editingRawMaterialLoadId.value = load.id
  Object.assign(rawMaterialForm, {
    raw_material:
      rawMaterials.value.find((material) => material.id === load.raw_material_id) || {
        id: load.raw_material_id,
        name: load.raw_material_name,
      },
    peso: String(load.peso ?? ''),
    production_line:
      productionLines.value.find((line) => line.id === load.production_line_id) || {
        id: load.production_line_id,
        name: load.production_line_name,
      },
    turno: load.turno,
  })
  openNumericKeypad('raw', 'peso', 'Peso kg', true)
}

function cancelRawMaterialEdit() {
  editingRawMaterialLoadId.value = null
  Object.assign(rawMaterialForm, {
    raw_material: null,
    peso: '',
    production_line: null,
    turno: null,
  })
  closeNumericKeypad()
}

async function useRoll() {
  saving.value = true
  try {
    await api('bobinas.usar', {
      method: 'POST',
      body: {
        bobina_id: useForm.bobina?.id,
        termoformadora_line_id: useForm.thermoforming_line?.id,
        area: useForm.thermoforming_line?.name,
      },
    })
    notify('positive', 'Bobina enviada')
    Object.assign(useForm, {
      bobina: null,
      thermoforming_line: useForm.thermoforming_line,
    })
    await loadDashboard()
  } catch (error) {
    notify('negative', error.message)
  } finally {
    saving.value = false
  }
}

function selectRoll(roll) {
  useForm.bobina = roll
}

function clearSelectedRoll() {
  useForm.bobina = null
}

function formatKg(value) {
  return Number(value || 0).toLocaleString('es-MX', { maximumFractionDigits: 2 })
}

function formatDateTime(value) {
  if (!value) return ''
  return new Date(value.replace(' ', 'T')).toLocaleString('es-MX', {
    day: '2-digit',
    month: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
  })
}

onMounted(() => {
  if (session.token) loadDashboard()
})
</script>
