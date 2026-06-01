<script setup lang="ts">
import axios from 'axios';
import { computed, onMounted, ref } from 'vue';

axios.defaults.headers.common.Accept = 'application/json';

interface User {
    id: number;
    name: string;
    email: string;
}

interface ExtractedProfile {
    techSkills: string[];
    yearsOfExperience: number | null;
    seniority: 'junior' | 'medior' | 'senior' | null;
    locationPreference: string | null;
}

interface Contact {
    id: number;
    name: string;
    email: string;
    phone: string;
    description: string;
    extracted_profile: ExtractedProfile | null;
}

interface ContactPayload {
    name: string;
    email: string;
    phone: string;
    description: string;
}

interface AuthResponse {
    user: User;
    token: string;
}

interface ItemResponse<T> {
    data: T;
}

interface ListResponse<T> {
    data: T[];
}

const storedToken = localStorage.getItem('auth_token');
const token = ref<string | null>(storedToken);
const user = ref<User | null>(null);
const contacts = ref<Contact[]>([]);
const loading = ref(false);
const extractingId = ref<number | null>(null);
const errorMessage = ref<string | null>(null);
const authMode = ref<'login' | 'register'>('login');
const editingId = ref<number | null>(null);

const authForm = ref({
    name: '',
    email: '',
    password: '',
});

const emptyContact = (): ContactPayload => ({
    name: '',
    email: '',
    phone: '',
    description: '',
});

const contactForm = ref<ContactPayload>(emptyContact());

const isAuthenticated = computed(() => Boolean(token.value && user.value));
const sortedContacts = computed(() => contacts.value);

function applyToken(nextToken: string | null): void {
    token.value = nextToken;

    if (nextToken) {
        localStorage.setItem('auth_token', nextToken);
        axios.defaults.headers.common.Authorization = `Bearer ${nextToken}`;
    } else {
        localStorage.removeItem('auth_token');
        delete axios.defaults.headers.common.Authorization;
    }
}

function extractErrorMessage(error: unknown): string {
    if (axios.isAxiosError(error)) {
        const data = error.response?.data as { message?: string; errors?: Record<string, string[]> } | undefined;

        if (data?.errors) {
            const firstError = Object.values(data.errors)[0]?.[0];
            if (firstError) {
                return firstError;
            }
        }

        if (data?.message) {
            return data.message;
        }
    }

    return 'Something went wrong. Please try again.';
}

async function runAction(action: () => Promise<void>): Promise<void> {
    loading.value = true;
    errorMessage.value = null;

    try {
        await action();
    } catch (error) {
        errorMessage.value = extractErrorMessage(error);
    } finally {
        loading.value = false;
    }
}

async function register(): Promise<void> {
    await runAction(async () => {
        const response = await axios.post<AuthResponse>('/api/register', authForm.value);
        user.value = response.data.user;
        applyToken(response.data.token);
        await fetchContacts();
    });
}

async function login(): Promise<void> {
    await runAction(async () => {
        const response = await axios.post<AuthResponse>('/api/login', {
            email: authForm.value.email,
            password: authForm.value.password,
        });
        user.value = response.data.user;
        applyToken(response.data.token);
        await fetchContacts();
    });
}

async function logout(): Promise<void> {
    await runAction(async () => {
        await axios.post('/api/logout');
        user.value = null;
        contacts.value = [];
        resetContactForm();
        applyToken(null);
    });
}

async function fetchCurrentUser(): Promise<void> {
    if (!token.value) {
        return;
    }

    applyToken(token.value);

    try {
        const response = await axios.get<{ user: User }>('/api/me');
        user.value = response.data.user;
        await fetchContacts();
    } catch {
        user.value = null;
        applyToken(null);
    }
}

async function fetchContacts(): Promise<void> {
    const response = await axios.get<ListResponse<Contact>>('/api/contacts');
    contacts.value = response.data.data;
}

async function saveContact(): Promise<void> {
    await runAction(async () => {
        if (editingId.value) {
            const response = await axios.put<ItemResponse<Contact>>(`/api/contacts/${editingId.value}`, contactForm.value);
            contacts.value = contacts.value.map((contact) => (contact.id === response.data.data.id ? response.data.data : contact));
        } else {
            const response = await axios.post<ItemResponse<Contact>>('/api/contacts', contactForm.value);
            contacts.value = [response.data.data, ...contacts.value];
        }

        resetContactForm();
    });
}

function editContact(contact: Contact): void {
    editingId.value = contact.id;
    contactForm.value = {
        name: contact.name,
        email: contact.email,
        phone: contact.phone,
        description: contact.description,
    };
}

function resetContactForm(): void {
    editingId.value = null;
    contactForm.value = emptyContact();
}

async function deleteContact(contact: Contact): Promise<void> {
    if (!window.confirm(`Delete ${contact.name}?`)) {
        return;
    }

    await runAction(async () => {
        await axios.delete(`/api/contacts/${contact.id}`);
        contacts.value = contacts.value.filter((item) => item.id !== contact.id);

        if (editingId.value === contact.id) {
            resetContactForm();
        }
    });
}

async function extractProfile(contact: Contact): Promise<void> {
    extractingId.value = contact.id;
    errorMessage.value = null;

    try {
        const response = await axios.post<ItemResponse<Contact>>(`/api/contacts/${contact.id}/extract-profile`);
        contacts.value = contacts.value.map((item) => (item.id === contact.id ? response.data.data : item));
    } catch (error) {
        errorMessage.value = extractErrorMessage(error);
    } finally {
        extractingId.value = null;
    }
}

onMounted(fetchCurrentUser);
</script>

<template>
    <main class="app-shell">
        <section class="hero">
            <div>
                <h1>Mini Contact Manager</h1>
                <p>Laravel REST API + Vue 3 app with OpenAI-powered profile extraction.</p>
            </div>
            <button v-if="isAuthenticated" class="secondary" :disabled="loading" @click="logout">
                Logout {{ user?.name }}
            </button>
        </section>

        <p v-if="errorMessage" class="error">{{ errorMessage }}</p>

        <section v-if="!isAuthenticated" class="card" style="max-width: 460px; margin: 0 auto;">
            <h2>{{ authMode === 'login' ? 'Login' : 'Create account' }}</h2>
            <form class="form-stack" @submit.prevent="authMode === 'login' ? login() : register()">
                <label v-if="authMode === 'register'">
                    Name
                    <input v-model="authForm.name" autocomplete="name" required>
                </label>
                <label>
                    Email
                    <input v-model="authForm.email" autocomplete="email" required type="email">
                </label>
                <label>
                    Password
                    <input v-model="authForm.password" autocomplete="current-password" minlength="8" required type="password">
                </label>
                <div class="actions">
                    <button class="primary" :disabled="loading" type="submit">
                        {{ loading ? 'Please wait…' : authMode === 'login' ? 'Login' : 'Register' }}
                    </button>
                    <button
                        class="secondary"
                        type="button"
                        @click="authMode = authMode === 'login' ? 'register' : 'login'"
                    >
                        {{ authMode === 'login' ? 'Need an account?' : 'Already registered?' }}
                    </button>
                </div>
            </form>
        </section>

        <section v-else class="grid">
            <form class="card form-stack" @submit.prevent="saveContact">
                <h2>{{ editingId ? 'Edit contact' : 'New contact' }}</h2>
                <label>
                    Name
                    <input v-model="contactForm.name" required>
                </label>
                <label>
                    Email
                    <input v-model="contactForm.email" required type="email">
                </label>
                <label>
                    Phone
                    <input v-model="contactForm.phone" required>
                </label>
                <label>
                    Description
                    <textarea v-model="contactForm.description" required />
                </label>
                <div class="actions">
                    <button class="primary" :disabled="loading" type="submit">
                        {{ editingId ? 'Save changes' : 'Add contact' }}
                    </button>
                    <button v-if="editingId" class="secondary" type="button" @click="resetContactForm">
                        Cancel
                    </button>
                </div>
            </form>

            <div class="card">
                <h2>Contacts</h2>
                <p v-if="sortedContacts.length === 0" class="muted">No contacts yet. Add your first one.</p>

                <div class="contact-list">
                    <article v-for="contact in sortedContacts" :key="contact.id" class="contact-card">
                        <div class="contact-header">
                            <div>
                                <h3>{{ contact.name }}</h3>
                                <p class="muted">{{ contact.email }} · {{ contact.phone }}</p>
                            </div>
                            <div class="actions">
                                <button class="secondary" type="button" @click="editContact(contact)">Edit</button>
                                <button class="danger" type="button" @click="deleteContact(contact)">Delete</button>
                            </div>
                        </div>

                        <p>{{ contact.description }}</p>

                        <div class="actions">
                            <button
                                class="primary"
                                :disabled="extractingId === contact.id"
                                type="button"
                                @click="extractProfile(contact)"
                            >
                                {{ extractingId === contact.id ? 'Extracting…' : 'Extract profil' }}
                            </button>
                        </div>

                        <section v-if="contact.extracted_profile" class="profile">
                            <h4>Extracted profile</h4>
                            <dl>
                                <dt>Tech skills</dt>
                                <dd>{{ contact.extracted_profile.techSkills.join(', ') || '—' }}</dd>
                                <dt>Experience</dt>
                                <dd>{{ contact.extracted_profile.yearsOfExperience ?? '—' }}</dd>
                                <dt>Seniority</dt>
                                <dd>{{ contact.extracted_profile.seniority ?? '—' }}</dd>
                                <dt>Location</dt>
                                <dd>{{ contact.extracted_profile.locationPreference ?? '—' }}</dd>
                            </dl>
                        </section>
                    </article>
                </div>
            </div>
        </section>
    </main>
</template>
