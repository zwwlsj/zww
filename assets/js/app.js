const state = {
    token: localStorage.getItem('chuyuan_token') || '',
    user: null,
    friends: [],
    requests: [],
    conversations: [],
    currentConversationId: null,
    messages: [],
    wallet: { balance: 0, transactions: [], last_checkin: null },
    tasks: [],
    products: [],
    items: [],
    admin: null,
};

const $ = (selector) => document.querySelector(selector);
const $$ = (selector) => Array.from(document.querySelectorAll(selector));

function showToast(message, type = 'success') {
    const container = $('#toastContainer');
    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    toast.textContent = message;
    container.appendChild(toast);
    setTimeout(() => toast.remove(), 3000);
}

function serializeForm(form) {
    return Object.fromEntries(new FormData(form).entries());
}

async function api(action, data = {}, options = {}) {
    const isFormData = data instanceof FormData;
    const response = await fetch(`api/index.php?action=${encodeURIComponent(action)}`, {
        method: options.method || 'POST',
        headers: {
            ...(state.token ? { Authorization: `Bearer ${state.token}` } : {}),
            ...(isFormData ? {} : { 'Content-Type': 'application/json' }),
        },
        body: options.method === 'GET' ? undefined : (isFormData ? data : JSON.stringify(data)),
    });
    const result = await response.json();
    if (!result.success) {
        throw new Error(result.message || '请求失败');
    }
    return result.data;
}

function switchAuthTab(tab) {
    $$('.tab-btn').forEach((btn) => btn.classList.toggle('active', btn.dataset.authTab === tab));
    $('#loginTab').classList.toggle('active', tab === 'login');
    $('#registerTab').classList.toggle('active', tab === 'register');
}

function switchView(view) {
    $$('.nav-item').forEach((btn) => btn.classList.toggle('active', btn.dataset.view === view));
    $$('.view').forEach((section) => section.classList.remove('active'));
    $(`#view-${view}`).classList.add('active');
    const titleMap = {
        dashboard: '控制台总览',
        chat: '聊天中心',
        friends: '好友关系',
        wallet: '鱼干钱包',
        tasks: '签到与任务',
        shop: '商城中心',
        ai: 'AI 助手',
        profile: '个人中心',
        admin: '管理后台',
    };
    $('#viewTitle').textContent = titleMap[view] || '初源CHAT';
}

function renderUser() {
    if (!state.user) return;
    $('#userName').textContent = state.user.nickname;
    $('#userEmail').textContent = state.user.email;
    $('#userAvatar').textContent = state.user.nickname.slice(0, 1) || '初';
    $('#coinBadge').textContent = `鱼干 ${state.user.fish_coins}`;
    $('#dashboardCoins').textContent = state.user.fish_coins;
    $('#profileNickname').value = state.user.nickname || '';
    $('#profileAvatar').value = state.user.avatar || '';
    $('#profileBio').value = state.user.bio || '';
}

function renderDashboard() {
    $('#dashboardFriends').textContent = state.friends.length;
    $('#dashboardConversations').textContent = state.conversations.length;
    $('#dashboardItems').textContent = state.items.length;

    const recentTransactions = $('#recentTransactions');
    recentTransactions.innerHTML = state.wallet.transactions.slice(0, 5).map((item) => `
        <div class="list-item">
            <strong>${item.description}</strong>
            <div>${item.direction === 'in' ? '+' : '-'}${item.amount} 鱼干</div>
            <div class="muted">${item.created_at}</div>
        </div>
    `).join('') || '<div class="empty-state">暂无流水记录</div>';

    const dashboardTasks = $('#dashboardTasks');
    dashboardTasks.innerHTML = state.tasks.slice(0, 4).map((task) => `
        <div class="list-item">
            <strong>${task.title}</strong>
            <div>${task.description}</div>
            <div class="muted">进度 ${task.progress || 0}/${task.target_count}</div>
        </div>
    `).join('') || '<div class="empty-state">暂无任务</div>';
}

function renderFriends() {
    $('#friendList').innerHTML = state.friends.map((friend) => `
        <div class="friend-card">
            <strong>${friend.nickname}</strong>
            <div>ID ${friend.id} · ${friend.email}</div>
            <div class="muted">${friend.bio || '暂无签名'}</div>
            <div class="row-actions">
                <button class="mini-btn" data-open-chat="${friend.id}">发消息</button>
                <button class="mini-btn" data-remove-friend="${friend.id}">删除</button>
            </div>
        </div>
    `).join('') || '<div class="empty-state">还没有好友，先去搜索吧</div>';

    $('#friendRequests').innerHTML = state.requests.map((req) => `
        <div class="list-item">
            <strong>${req.nickname}</strong>
            <div>${req.message || '请求加你为好友'}</div>
            <div class="row-actions">
                <button class="mini-btn" data-respond-request="${req.id}" data-decision="accept">同意</button>
                <button class="mini-btn" data-respond-request="${req.id}" data-decision="reject">拒绝</button>
            </div>
        </div>
    `).join('') || '<div class="empty-state">暂无待处理申请</div>';
}

function renderConversations() {
    $('#conversationList').innerHTML = state.conversations.map((item) => `
        <button class="list-item ${state.currentConversationId === Number(item.id) ? 'active' : ''}" data-conversation-id="${item.id}">
            <strong>${item.display_name}</strong>
            <div>${item.last_message || '还没有消息'}</div>
            <div class="muted">未读 ${item.unread_count || 0}</div>
        </button>
    `).join('') || '<div class="empty-state">暂无会话</div>';
}

function renderMessages() {
    const current = state.conversations.find((item) => Number(item.id) === Number(state.currentConversationId));
    $('#chatHeaderTitle').textContent = current ? current.display_name : '请选择会话';
    $('#messageList').innerHTML = state.messages.map((item) => `
        <div class="message-bubble ${Number(item.user_id) === Number(state.user.id) ? 'self' : ''}">
            <div class="message-meta">
                <span>${item.nickname}</span>
                <span>${item.created_at}</span>
            </div>
            <div>${item.content || ''}</div>
            ${item.attachment_path ? `<a href="${item.attachment_path}" target="_blank">附件：${item.attachment_name || '点击下载'}</a>` : ''}
            <div class="row-actions">
                <button class="mini-btn" data-favorite-message="${item.id}">收藏</button>
                ${Number(item.user_id) === Number(state.user.id) ? `<button class="mini-btn" data-recall-message="${item.id}">撤回</button>` : ''}
            </div>
        </div>
    `).join('') || '<div class="empty-state">发送第一条消息开始聊天吧</div>';
    $('#messageList').scrollTop = $('#messageList').scrollHeight;
}

function renderWallet() {
    $('#walletBalance').textContent = `${state.wallet.balance || 0} 鱼干`;
    $('#walletStreak').textContent = `${state.wallet.last_checkin?.streak || 0} 天`;
    $('#transactionList').innerHTML = state.wallet.transactions.map((item) => `
        <div class="list-item">
            <strong>${item.description}</strong>
            <div>${item.direction === 'in' ? '+' : '-'}${item.amount} 鱼干</div>
            <div class="muted">${item.type} · ${item.created_at}</div>
        </div>
    `).join('') || '<div class="empty-state">暂无鱼干流水</div>';
}

function renderTasks() {
    $('#taskList').innerHTML = state.tasks.map((task) => `
        <div class="list-item">
            <strong>${task.title}</strong>
            <div>${task.description}</div>
            <div class="muted">奖励 ${task.reward} 鱼干 · 进度 ${task.progress || 0}/${task.target_count}</div>
            <div class="row-actions">
                <button class="mini-btn" data-claim-task="${task.id}">领取奖励</button>
            </div>
        </div>
    `).join('') || '<div class="empty-state">暂无任务</div>';
}

function renderShop() {
    $('#productList').innerHTML = state.products.map((product) => `
        <div class="product-card">
            <strong>${product.name}</strong>
            <div>${product.description}</div>
            <div class="muted">${product.category_name} · ${product.price} 鱼干</div>
            <div class="row-actions">
                <button class="mini-btn" data-buy-product="${product.id}">购买</button>
            </div>
        </div>
    `).join('') || '<div class="empty-state">暂无商品</div>';

    $('#ownedItemList').innerHTML = state.items.map((item) => `
        <div class="product-card">
            <strong>${item.name}</strong>
            <div>${item.description}</div>
            <div class="muted">类型 ${item.product_type} ${Number(item.is_equipped) ? '· 已启用' : ''}</div>
            <div class="row-actions">
                <button class="mini-btn" data-equip-item="${item.id}">使用</button>
            </div>
        </div>
    `).join('') || '<div class="empty-state">你还没有购买任何商品</div>';
}

function renderAdmin() {
    if (!state.admin) {
        $('#adminUserList').innerHTML = '<div class="empty-state">当前账号不是管理员</div>';
        $('#adminProductList').innerHTML = '<div class="empty-state">无管理权限</div>';
        $('#adminOrderList').innerHTML = '<div class="empty-state">无管理权限</div>';
        return;
    }
    $('#adminUsers').textContent = state.admin.stats.users;
    $('#adminConversations').textContent = state.admin.stats.conversations;
    $('#adminMessages').textContent = state.admin.stats.messages;
    $('#adminOrders').textContent = state.admin.stats.orders;

    $('#adminUserList').innerHTML = state.admin.users.map((user) => `
        <div class="admin-row">
            <strong>${user.nickname}</strong>
            <div>${user.email}</div>
            <div class="muted">鱼干 ${user.fish_coins}</div>
        </div>
    `).join('') || '<div class="empty-state">暂无用户</div>';

    $('#adminProductList').innerHTML = state.admin.products.map((product) => `
        <div class="admin-row">
            <strong>${product.name}</strong>
            <div>${product.category_name} · ${product.price} 鱼干</div>
        </div>
    `).join('') || '<div class="empty-state">暂无商品</div>';

    $('#adminOrderList').innerHTML = state.admin.orders.map((order) => `
        <div class="admin-row">
            <strong>${order.product_name}</strong>
            <div>${order.nickname} · ${order.amount} 鱼干</div>
            <div class="muted">${order.created_at}</div>
        </div>
    `).join('') || '<div class="empty-state">暂无订单</div>';
}

async function refreshUser() {
    const data = await api('auth.me');
    state.user = data.user;
    renderUser();
}

async function loadFriends() {
    const data = await api('friend.list');
    state.friends = data.friends || [];
    state.requests = data.requests || [];
    renderFriends();
}

async function loadConversations() {
    const data = await api('chat.list');
    state.conversations = data.conversations || [];
    if (!state.currentConversationId && state.conversations.length) {
        state.currentConversationId = Number(state.conversations[0].id);
    }
    renderConversations();
    if (state.currentConversationId) {
        await loadMessages(state.currentConversationId);
    } else {
        state.messages = [];
        renderMessages();
    }
}

async function loadMessages(conversationId) {
    state.currentConversationId = Number(conversationId);
    renderConversations();
    const data = await api('chat.messages', { conversation_id: state.currentConversationId });
    state.messages = data.messages || [];
    renderMessages();
}

async function loadWallet() {
    const data = await api('wallet.summary');
    state.wallet = data;
    renderWallet();
}

async function loadTasks() {
    const data = await api('task.list');
    state.tasks = data.tasks || [];
    renderTasks();
}

async function loadShop() {
    const data = await api('shop.list');
    state.products = data.products || [];
    const items = await api('shop.my_items');
    state.items = items.items || [];
    renderShop();
}

async function loadAdmin() {
    if (!state.user?.is_admin) {
        state.admin = null;
        renderAdmin();
        return;
    }
    const [stats, users, products, orders] = await Promise.all([
        api('admin.stats'),
        api('admin.users'),
        api('admin.products'),
        api('admin.orders'),
    ]);
    state.admin = {
        stats,
        users: users.users || [],
        products: products.products || [],
        orders: orders.orders || [],
    };
    renderAdmin();
}

async function loadEverything() {
    await refreshUser();
    await Promise.all([loadFriends(), loadWallet(), loadTasks(), loadShop()]);
    await loadConversations();
    await loadAdmin();
    renderDashboard();
}

async function uploadChatFile(file) {
    const formData = new FormData();
    formData.append('file', file);
    return api('chat.upload', formData);
}

function enterApp() {
    $('#authShell').classList.add('hidden');
    $('#appShell').classList.remove('hidden');
}

function exitApp() {
    $('#authShell').classList.remove('hidden');
    $('#appShell').classList.add('hidden');
}

function bindEvents() {
    $$('.tab-btn').forEach((button) => button.addEventListener('click', () => switchAuthTab(button.dataset.authTab)));
    $$('.nav-item').forEach((button) => button.addEventListener('click', () => switchView(button.dataset.view)));
    $$('[data-nav-target]').forEach((button) => button.addEventListener('click', () => switchView(button.dataset.navTarget)));

    $('#loginForm').addEventListener('submit', async (event) => {
        event.preventDefault();
        try {
            const data = await api('auth.login', serializeForm(event.target));
            state.token = data.token;
            localStorage.setItem('chuyuan_token', state.token);
            enterApp();
            await loadEverything();
            showToast('登录成功');
        } catch (error) {
            showToast(error.message, 'error');
        }
    });

    $('#registerForm').addEventListener('submit', async (event) => {
        event.preventDefault();
        try {
            const data = await api('auth.register', serializeForm(event.target));
            state.token = data.token;
            localStorage.setItem('chuyuan_token', state.token);
            enterApp();
            await loadEverything();
            showToast('注册成功，已自动登录');
        } catch (error) {
            showToast(error.message, 'error');
        }
    });

    $('#logoutBtn').addEventListener('click', async () => {
        try {
            await api('auth.logout');
        } catch (error) {
            console.warn(error.message);
        }
        state.token = '';
        state.user = null;
        localStorage.removeItem('chuyuan_token');
        exitApp();
        showToast('已退出登录');
    });

    $('#searchUserForm').addEventListener('submit', async (event) => {
        event.preventDefault();
        try {
            const data = await api('user.search', serializeForm(event.target));
            $('#searchUserResults').innerHTML = (data.users || []).map((user) => `
                <div class="list-item">
                    <strong>${user.nickname}</strong>
                    <div>ID ${user.id} · ${user.email}</div>
                    <div class="muted">${user.bio || '暂无签名'}</div>
                    <div class="row-actions">
                        <button class="mini-btn" data-send-request="${user.id}">申请好友</button>
                    </div>
                </div>
            `).join('') || '<div class="empty-state">没有搜到用户</div>';
        } catch (error) {
            showToast(error.message, 'error');
        }
    });

    $('#sendMessageForm').addEventListener('submit', async (event) => {
        event.preventDefault();
        const form = event.target;
        const payload = serializeForm(form);
        payload.conversation_id = state.currentConversationId;
        try {
            const file = $('#chatFileInput').files[0];
            if (file) {
                const upload = await uploadChatFile(file);
                payload.type = file.type.startsWith('image/') ? 'image' : 'file';
                payload.attachment_path = upload.path;
                payload.attachment_name = upload.name;
            }
            await api('chat.send', payload);
            form.reset();
            $('#chatFileInput').value = '';
            await loadConversations();
        } catch (error) {
            showToast(error.message, 'error');
        }
    });

    $('#refreshChatBtn').addEventListener('click', async () => {
        try {
            await loadConversations();
            showToast('聊天列表已刷新');
        } catch (error) {
            showToast(error.message, 'error');
        }
    });

    $('#createGroupBtn').addEventListener('click', async () => {
        const name = prompt('请输入群名称');
        if (!name) return;
        const ids = prompt('请输入成员 ID，多个用英文逗号分隔，可留空');
        try {
            await api('chat.create_group', {
                name,
                member_ids: ids ? ids.split(',').map((item) => Number(item.trim())).filter(Boolean) : [],
            });
            await loadConversations();
            showToast('群聊创建成功');
        } catch (error) {
            showToast(error.message, 'error');
        }
    });

    $('#checkinBtn').addEventListener('click', async () => {
        try {
            const result = await api('wallet.checkin');
            showToast(`签到成功，获得 ${result.reward} 鱼干`);
            await Promise.all([refreshUser(), loadWallet(), loadTasks()]);
            renderDashboard();
        } catch (error) {
            showToast(error.message, 'error');
        }
    });

    $('#transferForm').addEventListener('submit', async (event) => {
        event.preventDefault();
        try {
            await api('wallet.transfer', serializeForm(event.target));
            event.target.reset();
            await Promise.all([refreshUser(), loadWallet()]);
            renderDashboard();
            showToast('转账成功');
        } catch (error) {
            showToast(error.message, 'error');
        }
    });

    $('#profileForm').addEventListener('submit', async (event) => {
        event.preventDefault();
        try {
            await api('user.update_profile', serializeForm(event.target));
            await Promise.all([refreshUser(), loadTasks()]);
            renderDashboard();
            showToast('资料已更新');
        } catch (error) {
            showToast(error.message, 'error');
        }
    });

    $('#passwordForm').addEventListener('submit', async (event) => {
        event.preventDefault();
        try {
            await api('user.change_password', serializeForm(event.target));
            event.target.reset();
            showToast('密码修改成功');
        } catch (error) {
            showToast(error.message, 'error');
        }
    });

    $('#aiForm').addEventListener('submit', async (event) => {
        event.preventDefault();
        const payload = serializeForm(event.target);
        if (!payload.message) return;
        const aiMessages = $('#aiMessages');
        aiMessages.insertAdjacentHTML('beforeend', `<div class="message-bubble self"><div class="message-meta"><span>你</span></div><div>${payload.message}</div></div>`);
        event.target.reset();
        try {
            const result = await api('ai.chat', payload);
            aiMessages.insertAdjacentHTML('beforeend', `<div class="message-bubble"><div class="message-meta"><span>AI 助手</span><span>${result.mode}</span></div><div>${result.reply}</div></div>`);
            aiMessages.scrollTop = aiMessages.scrollHeight;
        } catch (error) {
            showToast(error.message, 'error');
        }
    });

    document.body.addEventListener('click', async (event) => {
        const target = event.target;
        try {
            if (target.dataset.sendRequest) {
                await api('friend.send_request', { receiver_id: Number(target.dataset.sendRequest) });
                showToast('好友申请已发送');
            }
            if (target.dataset.respondRequest) {
                await api('friend.respond', { request_id: Number(target.dataset.respondRequest), decision: target.dataset.decision });
                await Promise.all([loadFriends(), loadConversations()]);
                renderDashboard();
                showToast('申请处理完成');
            }
            if (target.dataset.removeFriend) {
                await api('friend.remove', { friend_id: Number(target.dataset.removeFriend) });
                await loadFriends();
                renderDashboard();
                showToast('好友已删除');
            }
            if (target.dataset.openChat) {
                const friendId = Number(target.dataset.openChat);
                await api('chat.send', { friend_id: friendId, content: '你好，我们开始聊天吧。' });
                await loadConversations();
                switchView('chat');
            }
            if (target.dataset.conversationId) {
                await loadMessages(target.dataset.conversationId);
            }
            if (target.dataset.favoriteMessage) {
                await api('chat.favorite', { message_id: Number(target.dataset.favoriteMessage) });
                showToast('消息已收藏');
            }
            if (target.dataset.recallMessage) {
                await api('chat.recall', { message_id: Number(target.dataset.recallMessage) });
                await loadMessages(state.currentConversationId);
                showToast('消息已撤回');
            }
            if (target.dataset.claimTask) {
                await api('task.claim', { task_id: Number(target.dataset.claimTask) });
                await Promise.all([refreshUser(), loadWallet(), loadTasks()]);
                renderDashboard();
                showToast('奖励领取成功');
            }
            if (target.dataset.buyProduct) {
                await api('shop.purchase', { product_id: Number(target.dataset.buyProduct) });
                await Promise.all([refreshUser(), loadWallet(), loadShop()]);
                renderDashboard();
                showToast('购买成功');
            }
            if (target.dataset.equipItem) {
                await api('shop.equip', { item_id: Number(target.dataset.equipItem) });
                await Promise.all([refreshUser(), loadShop()]);
                renderDashboard();
                showToast('商品效果已启用');
            }
        } catch (error) {
            showToast(error.message, 'error');
        }
    });
}

async function boot() {
    bindEvents();
    switchAuthTab('login');
    switchView('dashboard');
    if (!state.token) {
        exitApp();
        return;
    }
    try {
        enterApp();
        await loadEverything();
        showToast('欢迎回来');
    } catch (error) {
        console.warn(error.message);
        state.token = '';
        localStorage.removeItem('chuyuan_token');
        exitApp();
    }
}

document.addEventListener('DOMContentLoaded', boot);
