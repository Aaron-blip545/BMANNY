import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

// Uses a local .env.local value for a physical device or tunnel. The emulator
// fallback remains available when no environment value is configured.
const API_BASE_URL = process.env.EXPO_PUBLIC_API_URL ?? 'http://10.0.2.2:8000/api';

const TOKEN_KEY = 'bmanny_auth_token';

async function getToken(): Promise<string | null> {
    if (Platform.OS === 'web') {
        return globalThis.localStorage?.getItem(TOKEN_KEY) ?? null;
    }

    return SecureStore.getItemAsync(TOKEN_KEY);
}

export async function getAuthToken(): Promise<string | null> {
    return getToken();
}

export function getApiBaseUrl(): string {
    return API_BASE_URL;
}

async function setToken(token: string): Promise<void> {
    if (Platform.OS === 'web') {
        globalThis.localStorage?.setItem(TOKEN_KEY, token);
        return;
    }

    await SecureStore.setItemAsync(TOKEN_KEY, token);
}

export async function clearToken(): Promise<void> {
    if (Platform.OS === 'web') {
        globalThis.localStorage?.removeItem(TOKEN_KEY);
        return;
    }

    await SecureStore.deleteItemAsync(TOKEN_KEY);
}

/**
 * The one place that knows how to talk to the backend. Every screen
 * calls this instead of writing its own fetch() calls - keeps the
 * "attach the token" logic in exactly one place.
 */
async function request(path: string, options: RequestInit = {}) {
    const token = await getToken();

    const response = await fetch(`${API_BASE_URL}${path}`, {
        cache: 'no-store',
        ...options,
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'Cache-Control': 'no-cache, no-store',
            Pragma: 'no-cache',
            ...(token ? { Authorization: `Bearer ${token}` } : {}),
            ...options.headers,
        },
    });

    const data = await response.json();

    if (!response.ok) {
        // Laravel validation errors come back as { message, errors: {...} }
        const message = data.errors
            ? Object.values(data.errors).flat().join('\n')
            : data.message || 'Something went wrong.';
        throw new Error(message);
    }

    return data;
}

export async function login(email: string, password: string) {
    const data = await request('/login', {
        method: 'POST',
        body: JSON.stringify({ email, password }),
    });

    await setToken(data.token);

    return data.user;
}

export async function requestPasswordReset(email: string) {
    return request('/forgot-password', {
        method: 'POST',
        body: JSON.stringify({ email: email.trim().toLowerCase() }),
    });
}

export async function logout() {
    const { disconnectRealtime } = await import('./realtime');
    disconnectRealtime();
    await clearToken();
}

export async function getProducts() {
    return request('/products');
}

export async function getPaymentAccounts(): Promise<Array<{ bank: string; account_name: string; account_number: string }>> {
    const data = await request('/payment-accounts');
    return Array.isArray(data.accounts) ? data.accounts : [];
}

export async function getProductCategories(): Promise<string[]> {
    return request('/product-categories').catch(() => []);
}

export async function getCustomizationMaterials(): Promise<{
    all: Array<{ product_id: number; name: string; sku: string; category: string; price: number; rate?: number; unit_of_measure?: string; stock_quantity: number; in_stock: boolean }>;
    raw_materials?: Array<{ product_id: number; name: string; sku: string; category: string; price: number; rate?: number; unit_of_measure?: string; stock_quantity: number; in_stock: boolean }>;
    flavors: Array<{ product_id: number; name: string; sku: string; category: string; price: number; stock_quantity: number; in_stock: boolean }>;
    packaging: Array<{ product_id: number; name: string; sku: string; category: string; price: number; stock_quantity: number; in_stock: boolean }>;
    packaging_options?: Array<{ packaging_id: number; name: string; category: string; description: string | null; is_available: boolean }>;
    customization_options?: Array<{ customization_id: number; name: string; customization_type: string | null; description: string | null; is_available: boolean }>;
}> {
    return request('/customization-materials');
}

export async function register(data: {
    full_name: string;
    email: string;
    password: string;
    phone_number: string;
    password_confirmation: string;
    business_name: string;
    business_type: string;
    contact_person: string;
    business_address: string;
}) {
    const response = await request('/register', {
        method: 'POST',
        body: JSON.stringify(data),
    });

    // Backend already returns a token on successful registration - just
    // like login, so we can skip straight to logged-in instead of
    // making the person log in again right after signing up.
    await setToken(response.token);

    return response.user;
}


export function resolveImageUrl(urlOrPath?: string | null): string | null {
    if (!urlOrPath) return null;
    if (urlOrPath.startsWith('http://') || urlOrPath.startsWith('https://')) {
        const baseHostMatch = API_BASE_URL.match(/^https?:\/\/[^\/]+/);
        if (baseHostMatch) {
            return urlOrPath.replace(/^https?:\/\/(localhost|127\.0\.0\.1)(:\d+)?/, baseHostMatch[0]);
        }
        return urlOrPath;
    }
    const baseHost = API_BASE_URL.replace(/\/api\/?$/, '');
    const cleanPath = urlOrPath.startsWith('/') ? urlOrPath : `/${urlOrPath}`;
    return `${baseHost}${cleanPath}`;
}

export async function getConversations() {
    return request('/conversations');
}

/** Active Sales Agents a customer can start a one-to-one chat with. */
export async function getSalesAgents(): Promise<Array<{ user_id: number; full_name: string }>> {
    return request('/sales-agents');
}

export async function getConversation(otherUserId: number) {
    return request(`/messages/${otherUserId}`);
}

export async function sendMessage(
    receiverId: number,
    messageBody?: string | null,
    inquiryId?: number,
    imageUri?: string | null,
) {
    if (imageUri) {
        const token = await getToken();
        const form = new FormData();
        form.append('receiver_id', String(receiverId));
        if (messageBody && messageBody.trim()) {
            form.append('message_body', messageBody.trim());
        }
        if (inquiryId) {
            form.append('inquiry_id', String(inquiryId));
        }

        const filename = imageUri.split('/').pop() || 'chat_image.jpg';
        const extensionMatch = /\.(\w+)$/.exec(filename);
        const type = extensionMatch ? `image/${extensionMatch[1]}` : 'image/jpeg';

        form.append('image', { uri: imageUri, name: filename, type } as any);

        return new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();
            xhr.open('POST', `${API_BASE_URL}/messages`);
            xhr.setRequestHeader('Accept', 'application/json');
            if (token) {
                xhr.setRequestHeader('Authorization', `Bearer ${token}`);
            }

            xhr.onload = () => {
                let data: any = {};
                try {
                    data = JSON.parse(xhr.responseText);
                } catch { }

                if (xhr.status >= 200 && xhr.status < 300) {
                    resolve(data);
                    return;
                }

                const message = data.errors
                    ? Object.values(data.errors).flat().join('\n')
                    : data.message || 'Something went wrong.';
                reject(new Error(message));
            };

            xhr.onerror = () => reject(new Error('Network request failed.'));
            xhr.send(form as any);
        });
    }

    return request('/messages', {
        method: 'POST',
        body: JSON.stringify({
            receiver_id: receiverId,
            message_body: messageBody?.trim() || null,
            inquiry_id: inquiryId ?? null,
        }),
    });
}

export async function markConversationRead(otherUserId: number) {
    return request(`/messages/${otherUserId}/read`, { method: 'POST' });
}

/**
 * Return the currently logged-in user's profile including their
 * businessClient (client_id) so we don't need a separate request.
 */
export async function getMe() {
    return request('/user');
}

/** Public Reverb connection information for the signed-in mobile app. */
export async function getRealtimeConfig() {
    return request('/realtime/config');
}

export async function updateMyProfile(data: {
    full_name: string;
    phone_number: string | null;
    business_address: string | null;
}) {
    return request('/user/profile', {
        method: 'PATCH',
        body: JSON.stringify(data),
    });
}

/** Upload a customer profile image without changing the rest of their profile. */
export async function uploadMyProfilePicture(imageUri: string) {
    const token = await getToken();
    const form = new FormData();
    const filename = imageUri.split('/').pop() || 'profile-picture.jpg';
    const extension = filename.split('.').pop()?.toLowerCase();
    const type = extension === 'png'
        ? 'image/png'
        : extension === 'webp'
            ? 'image/webp'
            : 'image/jpeg';

    form.append('profile_picture', { uri: imageUri, name: filename, type } as any);

    return new Promise<any>((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', `${API_BASE_URL}/user/profile/picture`);
        xhr.setRequestHeader('Accept', 'application/json');
        if (token) {
            xhr.setRequestHeader('Authorization', `Bearer ${token}`);
        }

        xhr.onload = () => {
            let data: any = {};
            try {
                data = JSON.parse(xhr.responseText);
            } catch { }

            if (xhr.status >= 200 && xhr.status < 300) {
                resolve(data);
                return;
            }

            const message = data.errors
                ? Object.values(data.errors).flat().join('\n')
                : data.message || 'Could not upload the profile picture.';
            reject(new Error(message));
        };

        xhr.onerror = () => reject(new Error('Network request failed.'));
        xhr.send(form as any);
    });
}

/**
 * Submit a new rebranding / private-label inquiry to the backend.
 * clientId comes from the user's businessClient profile.
 */
export async function submitInquiry(
    clientId: number,
    customizations: {
        customization_type?: string;
        selected_package?: string;
        requested_quantity?: number;
        packaging_type: string;
        packaging_finish?: string;
        serving_size?: string;
        formulation_notes?: string;
        requested_ingredient_note?: string;
        client_notes?: string;
    }[]
) {
    return request('/inquiries', {
        method: 'POST',
        body: JSON.stringify({ client_id: clientId, customizations }),
    });
}

export async function submitNewProductRequest(payload: {
    product_name: string;
    category: string;
    packaging_type: string;
    target_quantity: string;
    key_ingredients?: string;
    formulation_notes?: string;
    client_notes?: string;
}) {
    return request('/product-requests', {
        method: 'POST',
        body: JSON.stringify(payload),
    });
}

export async function uploadInquiryDesign(inquiryId: number, imageUri: string) {
    const token = await getToken();
    const form = new FormData();
    const name = `brand-artwork-${Date.now()}.jpg`;
    form.append('design', { uri: imageUri, name, type: 'image/jpeg' } as any);
    return new Promise<any>((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', `${API_BASE_URL}/inquiries/${inquiryId}/upload-design`);
        xhr.setRequestHeader('Accept', 'application/json');
        if (token) xhr.setRequestHeader('Authorization', `Bearer ${token}`);
        xhr.onload = () => xhr.status >= 200 && xhr.status < 300 ? resolve(JSON.parse(xhr.responseText || '{}')) : reject(new Error(JSON.parse(xhr.responseText || '{}').message || 'Could not upload artwork.'));
        xhr.onerror = () => reject(new Error('Network request failed.'));
        xhr.send(form as any);
    });
}

export async function submitOrderDesignUpdate(
    orderId: number,
    payload: { brandName?: string; designNotes?: string; imageUri?: string | null }
) {
    const token = await getToken();
    const form = new FormData();
    if (payload.brandName?.trim()) form.append('brand_name', payload.brandName.trim());
    if (payload.designNotes?.trim()) form.append('design_notes', payload.designNotes.trim());
    if (payload.imageUri) {
        const name = `order-logo-${orderId}-${Date.now()}.jpg`;
        form.append('design', { uri: payload.imageUri, name, type: 'image/jpeg' } as any);
    }
    return new Promise<any>((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', `${API_BASE_URL}/orders/${orderId}/design-update`);
        xhr.setRequestHeader('Accept', 'application/json');
        if (token) xhr.setRequestHeader('Authorization', `Bearer ${token}`);
        xhr.onload = () =>
            xhr.status >= 200 && xhr.status < 300
                ? resolve(JSON.parse(xhr.responseText || '{}'))
                : reject(new Error(JSON.parse(xhr.responseText || '{}').message || 'Could not send design update.'));
        xhr.onerror = () => reject(new Error('Network request failed.'));
        xhr.send(form as any);
    });
}

/**
 * Fetch all orders belonging to the authenticated customer.
 */
export async function getMyOrders() {
    return request('/orders/my-orders');
}

/**
 * Fetch all inquiries submitted by the authenticated customer.
 */
export async function getMyInquiries() {
    return request('/inquiries/my-inquiries');
}

/**
 * Submit a quick-reorder by cloning the customizations from a previous
 * completed/delivered order into a new pending inquiry. The sales team
 * will be notified automatically.
 */
export async function reorderFromOrder(orderId: number) {
    return request(`/orders/${orderId}/reorder`, { method: 'POST' });
}

/**
 * Fetch the authenticated customer's Gold/Elite stored packaging (MOQ) balances.
 */
export async function getPackagingBalances() {
    return request('/packaging-balances');
}

/**
 * Submit a repeat-batch reorder (production cost only) or packaging replenishment
 * (unlocked strictly when remaining pouches reach 0 or expire).
 */
export async function submitBatchReorder(balanceId: number, batchQuantity: number, requestReplenishment = false) {
    return request(`/packaging-balances/${balanceId}/reorder`, {
        method: 'POST',
        body: JSON.stringify({
            batch_quantity: batchQuantity,
            request_replenishment: requestReplenishment,
        }),
    });
}

/**
 * Cancel an inquiry that hasn't been paid for yet. Requires a reason.
 * The backend now accepts cancellation when:
 *  - No quotation exists yet (pending/reviewed)
 *  - A quotation was sent but payment has NOT been submitted
 */
export async function cancelInquiry(inquiryId: number, reason: string) {
    return request(`/inquiries/${inquiryId}/cancel`, {
        method: 'POST',
        body: JSON.stringify({ cancellation_reason: reason }),
    });
}

/**
 * Fetch all quotations sent to the authenticated customer.
 */
export async function getMyQuotations() {
    return request('/quotations/my-quotes');
}

/**
 * Submit proof of payment for a quotation that's awaiting payment.
 * This does NOT create an order - the sales agent still has to review
 * the proof and accept the quotation first.
 *
 * IMPORTANT: this deliberately uses XMLHttpRequest instead of `fetch()`.
 * Expo SDK 53+ (with the New Architecture) replaces the global `fetch`
 * with its own WinterCG-compliant implementation, which only accepts
 * real Blob/File parts in a FormData body. expo-image-picker only gives
 * us a local file `uri`, so appending the classic React Native shorthand
 * `{ uri, name, type }` to a FormData throws:
 *   "Unsupported FormDataPart implementation"
 * XMLHttpRequest is React Native's own networking bridge (unrelated to
 * Expo's fetch polyfill) and still supports that shorthand correctly.
 */
export async function submitQuotationPayment(
    quotationId: number,
    paymentMethod: 'gcash' | 'bank_transfer' | 'card' | 'cod' | string,
    proofImageUri?: string | null,
) {
    const token = await getToken();

    const form = new FormData();
    form.append('payment_method', paymentMethod);

    if (proofImageUri) {
        const filename = proofImageUri.split('/').pop() || 'proof.jpg';
        const extensionMatch = /\.(\w+)$/.exec(filename);
        const type = extensionMatch ? `image/${extensionMatch[1]}` : 'image/jpeg';

        form.append('proof', { uri: proofImageUri, name: filename, type } as any);
    }

    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', `${API_BASE_URL}/quotations/${quotationId}/pay`);
        xhr.setRequestHeader('Accept', 'application/json');
        if (token) {
            xhr.setRequestHeader('Authorization', `Bearer ${token}`);
        }
        // Deliberately no 'Content-Type' header - XHR sets the multipart
        // boundary itself when sending a FormData body. Setting it
        // manually breaks the upload.

        xhr.onload = () => {
            let data: any = {};
            try {
                data = JSON.parse(xhr.responseText);
            } catch {
                // Non-JSON response (e.g. a raw 500 HTML page) - fall through
                // to the generic error message below.
            }

            if (xhr.status >= 200 && xhr.status < 300) {
                resolve(data);
                return;
            }

            const message = data.errors
                ? Object.values(data.errors).flat().join('\n')
                : data.message || 'Something went wrong.';
            reject(new Error(message));
        };

        xhr.onerror = () => reject(new Error('Network request failed.'));

        xhr.send(form as any);
    });
}

/** Submit the remaining balance only after BMANNY marks an order ready for pickup. */
export async function submitBalancePayment(orderId: number, proofImageUri: string) {
    const token = await getToken();
    const form = new FormData();
    form.append('payment_method', 'bank_transfer');
    const filename = proofImageUri.split('/').pop() || 'balance-proof.jpg';
    form.append('proof', { uri: proofImageUri, name: filename, type: 'image/jpeg' } as any);

    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', `${API_BASE_URL}/orders/${orderId}/balance-payment`);
        xhr.setRequestHeader('Accept', 'application/json');
        if (token) xhr.setRequestHeader('Authorization', `Bearer ${token}`);
        xhr.onload = () => {
            let data: any = {};
            try { data = JSON.parse(xhr.responseText); } catch {}
            if (xhr.status >= 200 && xhr.status < 300) return resolve(data);
            reject(new Error(data.message || 'Unable to submit the balance payment.'));
        };
        xhr.onerror = () => reject(new Error('Network request failed.'));
        xhr.send(form as any);
    });
}

/**
 * Real-Time Notifications API
 */
export async function getNotifications(limit = 30) {
    return request(`/notifications?limit=${limit}`);
}

export async function getUnreadNotificationCount(): Promise<{ unread_count: number }> {
    return request('/notifications/unread-count');
}

export async function markNotificationRead(notificationId: number) {
    return request(`/notifications/${notificationId}/read`, {
        method: 'PATCH',
    });
}

export async function markAllNotificationsRead() {
    return request('/notifications/read-all', {
        method: 'POST',
    });
}

export async function deleteNotification(notificationId: number) {
    return request(`/notifications/${notificationId}`, {
        method: 'DELETE',
    });
}

/**
 * Shared Product Reviews API (database-backed so all clients see each other's reviews)
 */
export interface ProductReviewPayload {
    id: string;
    user_id: number;
    author: string;
    avatar: string;
    avatar_url?: string | null;
    rating: number;
    comment: string;
    photos?: string[];
    created_at?: string | null;
    updated_at?: string | null;
    is_edited?: boolean;
}

export async function getProductReviews(productTypeId: number): Promise<ProductReviewPayload[]> {
    const res = await request(`/products/${productTypeId}/reviews`);
    if (Array.isArray(res)) return res;
    return Array.isArray(res?.reviews) ? res.reviews : [];
}

function sendMultipartReviewRequest(
    url: string,
    payload: {
        rating: number;
        comment: string;
        author_name?: string;
        photos?: string[];
        isUpdate?: boolean;
    },
): Promise<{ review: ProductReviewPayload; message?: string }> {
    return (async () => {
        const token = await getToken();
        const form = new FormData();
        form.append('rating', String(payload.rating));
        form.append('comment', payload.comment);
        if (payload.author_name && payload.author_name.trim()) {
            form.append('author_name', payload.author_name.trim());
        }

        const photos = payload.photos ?? [];
        const keepPhotos: string[] = [];
        const newLocalPhotos: string[] = [];

        for (const uri of photos) {
            if (!uri || typeof uri !== 'string') continue;
            if (uri.startsWith('http://') || uri.startsWith('https://')) {
                keepPhotos.push(uri);
            } else {
                newLocalPhotos.push(uri);
            }
        }

        if (payload.isUpdate) {
            for (const urlItem of keepPhotos) {
                form.append('keep_photos[]', urlItem);
            }
        }

        newLocalPhotos.forEach((uri, idx) => {
            const filename = uri.split('/').pop() || `review-${idx + 1}.jpg`;
            const extensionMatch = /\.(\w+)$/.exec(filename);
            const ext = extensionMatch ? extensionMatch[1].toLowerCase() : 'jpeg';
            const type = ext === 'png' ? 'image/png' : ext === 'webp' ? 'image/webp' : 'image/jpeg';
            form.append('photos[]', { uri, name: filename, type } as any);
        });

        return new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();
            xhr.open('POST', `${API_BASE_URL}${url}`);
            xhr.setRequestHeader('Accept', 'application/json');
            if (token) {
                xhr.setRequestHeader('Authorization', `Bearer ${token}`);
            }

            xhr.onload = () => {
                let data: any = {};
                try {
                    data = JSON.parse(xhr.responseText);
                } catch {}

                if (xhr.status >= 200 && xhr.status < 300) {
                    const reviewObj: ProductReviewPayload = data?.review ?? data;
                    resolve({ review: reviewObj, message: data?.message });
                    return;
                }

                const message = data.errors
                    ? Object.values(data.errors).flat().join('\n')
                    : data.message || 'Unable to save your review.';
                reject(new Error(message));
            };

            xhr.onerror = () => reject(new Error('Network request failed.'));
            xhr.send(form as any);
        });
    })();
}

export async function createProductReview(
    productTypeId: number,
    data: { rating: number; comment: string; author_name?: string; photos?: string[] },
) {
    return sendMultipartReviewRequest(`/products/${productTypeId}/reviews`, {
        ...data,
        isUpdate: false,
    });
}

export async function updateProductReview(
    reviewId: string | number,
    data: { rating: number; comment: string; author_name?: string; photos?: string[] },
) {
    return sendMultipartReviewRequest(`/reviews/${reviewId}`, {
        ...data,
        isUpdate: true,
    });
}

export async function deleteProductReview(reviewId: string | number) {
    return request(`/reviews/${reviewId}`, {
        method: 'DELETE',
    });
}
