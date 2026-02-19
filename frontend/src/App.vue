<script setup>
import { computed, onMounted, reactive, ref } from "vue";
import { api } from "./lib/api";
import { clearToken, getToken, setToken } from "./lib/auth";
import { createRequestSchema } from "./lib/schemas";

const statuses = ["new", "assigned", "in_progress", "done", "canceled"];

const loading = ref(false);
const errorMessage = ref("");
const successMessage = ref("");
const user = ref(null);
const token = ref(getToken());

const activeTab = ref("create");

const loginForm = reactive({
  name: "",
  password: "",
});

const createForm = reactive({
  clientName: "",
  phone: "",
  address: "",
  problemText: "",
});

const filterStatus = ref("");
const requests = ref([]);
const masters = ref([]);
const selectedMaster = reactive({});
const eventsByRequest = reactive({});
const eventsLoading = reactive({});

const canSeeDispatcher = computed(() => user.value?.role === "dispatcher");
const canSeeMaster = computed(() => user.value?.role === "master");

function resetMessage() {
  errorMessage.value = "";
  successMessage.value = "";
}

function getApiError(error) {
  return (
    error?.response?.data?.message ??
    error?.response?.data?.error ??
    error?.message ??
    "Unexpected error"
  );
}

async function login() {
  resetMessage();
  loading.value = true;

  try {
    const { data } = await api.post("/auth/login", loginForm);
    token.value = data.token;
    setToken(data.token);
    user.value = data.user;
    successMessage.value = `Logged in as ${data.user.name} (${data.user.role})`;
    if (data.user.role === "dispatcher") {
      activeTab.value = "dispatcher";
      await loadMasters();
    } else {
      activeTab.value = "master";
    }
    await loadRequests();
  } catch (error) {
    errorMessage.value = getApiError(error);
  } finally {
    loading.value = false;
  }
}

async function restoreSession() {
  if (!token.value) {
    return;
  }

  loading.value = true;
  try {
    const { data } = await api.get("/auth/me");
    user.value = data.user;
    if (data.user.role === "dispatcher") {
      await loadMasters();
    }
    await loadRequests();
  } catch {
    clearToken();
    token.value = null;
    user.value = null;
  } finally {
    loading.value = false;
  }
}

async function logout() {
  resetMessage();
  try {
    await api.post("/auth/logout");
  } catch {
    // Ignore logout API failures and clear local state.
  }
  clearToken();
  token.value = null;
  user.value = null;
  requests.value = [];
  masters.value = [];
  Object.keys(eventsByRequest).forEach((key) => delete eventsByRequest[key]);
}

async function loadMasters() {
  if (!canSeeDispatcher.value) {
    return;
  }
  const { data } = await api.get("/masters");
  masters.value = data.data;
}

async function loadRequests() {
  if (!user.value) {
    return;
  }

  loading.value = true;
  resetMessage();
  try {
    const params = {};
    if (filterStatus.value) {
      params.status = filterStatus.value;
    }
    const { data } = await api.get("/requests", { params });
    requests.value = data.data;
  } catch (error) {
    errorMessage.value = getApiError(error);
  } finally {
    loading.value = false;
  }
}

async function createRequest() {
  resetMessage();
  const parsed = createRequestSchema.safeParse(createForm);
  if (!parsed.success) {
    errorMessage.value = parsed.error.issues.map((issue) => issue.message).join("; ");
    return;
  }

  loading.value = true;
  try {
    await api.post("/requests", parsed.data);
    successMessage.value = "Request created";
    createForm.clientName = "";
    createForm.phone = "";
    createForm.address = "";
    createForm.problemText = "";
    await loadRequests();
  } catch (error) {
    errorMessage.value = getApiError(error);
  } finally {
    loading.value = false;
  }
}

async function assignMaster(requestId) {
  resetMessage();
  const assignedTo = Number(selectedMaster[requestId]);
  if (!assignedTo) {
    errorMessage.value = "Select master first";
    return;
  }

  loading.value = true;
  try {
    await api.patch(`/requests/${requestId}/assign`, { assignedTo });
    successMessage.value = "Master assigned";
    await loadRequests();
  } catch (error) {
    errorMessage.value = getApiError(error);
  } finally {
    loading.value = false;
  }
}

async function cancelRequest(requestId) {
  resetMessage();
  loading.value = true;
  try {
    await api.patch(`/requests/${requestId}/cancel`);
    successMessage.value = "Request canceled";
    await loadRequests();
  } catch (error) {
    errorMessage.value = getApiError(error);
  } finally {
    loading.value = false;
  }
}

async function takeRequest(requestId) {
  resetMessage();
  loading.value = true;
  try {
    await api.patch(`/requests/${requestId}/take`);
    successMessage.value = "Request taken to work";
    await loadRequests();
  } catch (error) {
    errorMessage.value = getApiError(error);
  } finally {
    loading.value = false;
  }
}

async function completeRequest(requestId) {
  resetMessage();
  loading.value = true;
  try {
    await api.patch(`/requests/${requestId}/complete`);
    successMessage.value = "Request completed";
    await loadRequests();
  } catch (error) {
    errorMessage.value = getApiError(error);
  } finally {
    loading.value = false;
  }
}

async function toggleEvents(requestId) {
  if (eventsByRequest[requestId]) {
    delete eventsByRequest[requestId];
    return;
  }
  eventsLoading[requestId] = true;
  try {
    const { data } = await api.get(`/requests/${requestId}/events`);
    eventsByRequest[requestId] = data.data;
  } catch (error) {
    errorMessage.value = getApiError(error);
  } finally {
    eventsLoading[requestId] = false;
  }
}

onMounted(async () => {
  await restoreSession();
});
</script>

<template>
  <div class="page">
    <h1>Repair Service</h1>

    <div v-if="!user" class="card">
      <h2>Login</h2>
      <form class="grid" @submit.prevent="login">
        <label>
          Name
          <input v-model="loginForm.name" type="text" required />
        </label>
        <label>
          Password
          <input v-model="loginForm.password" type="password" required />
        </label>
        <button :disabled="loading" type="submit">Login</button>
      </form>
      <p class="hint">Seed users: dispatcher1 / master1 / master2, password: password</p>
    </div>

    <template v-else>
      <div class="topbar">
        <div>
          <strong>{{ user.name }}</strong> ({{ user.role }})
        </div>
        <button @click="logout">Logout</button>
      </div>

      <div class="tabs">
        <button :class="{ active: activeTab === 'create' }" @click="activeTab = 'create'">
          Create Request
        </button>
        <button
          v-if="canSeeDispatcher"
          :class="{ active: activeTab === 'dispatcher' }"
          @click="
            activeTab = 'dispatcher';
            loadRequests();
            loadMasters();
          "
        >
          Dispatcher Panel
        </button>
        <button
          v-if="canSeeMaster"
          :class="{ active: activeTab === 'master' }"
          @click="
            activeTab = 'master';
            loadRequests();
          "
        >
          Master Panel
        </button>
      </div>

      <div v-if="activeTab === 'create'" class="card">
        <h2>Create Request</h2>
        <form class="grid" @submit.prevent="createRequest">
          <label>
            Client Name
            <input v-model="createForm.clientName" type="text" required />
          </label>
          <label>
            Phone
            <input v-model="createForm.phone" type="text" required />
          </label>
          <label>
            Address
            <input v-model="createForm.address" type="text" required />
          </label>
          <label>
            Problem Text
            <textarea v-model="createForm.problemText" rows="4" required />
          </label>
          <button :disabled="loading" type="submit">Create</button>
        </form>
      </div>

      <div v-if="activeTab === 'dispatcher'" class="card">
        <h2>Dispatcher Panel</h2>
        <div class="row">
          <label>
            Filter status
            <select v-model="filterStatus" @change="loadRequests">
              <option value="">All</option>
              <option v-for="status in statuses" :key="status" :value="status">
                {{ status }}
              </option>
            </select>
          </label>
          <button :disabled="loading" @click="loadRequests">Refresh</button>
        </div>

        <table>
          <thead>
            <tr>
              <th>ID</th>
              <th>Client</th>
              <th>Phone</th>
              <th>Status</th>
              <th>Assigned To</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in requests" :key="item.id">
              <td>{{ item.id }}</td>
              <td>{{ item.client_name }}</td>
              <td>{{ item.phone }}</td>
              <td>{{ item.status }}</td>
              <td>{{ item.assigned_to ?? "-" }}</td>
              <td>
                <div class="actions">
                  <select v-model="selectedMaster[item.id]">
                    <option :value="undefined">Select master</option>
                    <option v-for="master in masters" :key="master.id" :value="master.id">
                      {{ master.name }}
                    </option>
                  </select>
                  <button @click="assignMaster(item.id)">Assign</button>
                  <button @click="cancelRequest(item.id)">Cancel</button>
                  <button @click="toggleEvents(item.id)">
                    {{ eventsByRequest[item.id] ? "Hide events" : "Show events" }}
                  </button>
                </div>
                <div v-if="eventsLoading[item.id]" class="hint">Loading events...</div>
                <ul v-if="eventsByRequest[item.id]" class="events">
                  <li v-for="event in eventsByRequest[item.id]" :key="event.id">
                    {{ event.event_type }}: {{ event.from_status ?? "-" }} -> {{ event.to_status ?? "-" }}
                  </li>
                </ul>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="activeTab === 'master'" class="card">
        <h2>Master Panel</h2>
        <button :disabled="loading" @click="loadRequests">Refresh</button>
        <table>
          <thead>
            <tr>
              <th>ID</th>
              <th>Client</th>
              <th>Address</th>
              <th>Problem</th>
              <th>Status</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in requests" :key="item.id">
              <td>{{ item.id }}</td>
              <td>{{ item.client_name }}</td>
              <td>{{ item.address }}</td>
              <td>{{ item.problem_text }}</td>
              <td>{{ item.status }}</td>
              <td class="actions">
                <button :disabled="item.status !== 'assigned'" @click="takeRequest(item.id)">
                  Take
                </button>
                <button :disabled="item.status !== 'in_progress'" @click="completeRequest(item.id)">
                  Complete
                </button>
                <button @click="toggleEvents(item.id)">
                  {{ eventsByRequest[item.id] ? "Hide events" : "Show events" }}
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <p v-if="errorMessage" class="error">{{ errorMessage }}</p>
    <p v-if="successMessage" class="success">{{ successMessage }}</p>
  </div>
</template>
