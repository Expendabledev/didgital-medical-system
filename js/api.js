// js/api.js - Fixed API Integration for PHP Backend
class HealthCentreAPI {
    constructor() {
        // FIXED: Updated base URL to match your localhost setup
        this.baseURL = 'http://localhost/swepgroup2/api'; // Full localhost URL
        this.token = null; // Will be set after login
        this.user = null; // Will be set after login
    }

    // FIXED: Improved connection test method
    async testConnection() {
        try {
            console.log('Testing connection to:', `${this.baseURL}/dashboard/index.php`);
            
            const response = await fetch(`${this.baseURL}/dashboard/index.php`, {
                method: 'GET',
                headers: { 
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                credentials: 'include',
                // Add timeout to prevent hanging
                signal: AbortSignal.timeout(5000) // 5 second timeout
            });
            
            console.log('Connection test response status:', response.status);
            console.log('Connection test response ok:', response.ok);
            
            // Consider connection successful if:
            // - Status is 200 (authenticated and working)
            // - Status is 401 (server is running but needs auth)
            // - Status is 403 (server is running but access denied)
            const isConnected = response.ok || response.status === 401 || response.status === 403;
            
            if (!isConnected) {
                console.log('Backend server not responding properly. Status:', response.status);
            }
            
            return isConnected;
            
        } catch (error) {
            console.error('Connection test failed:', error);
            
            // Check if it's a timeout or network error
            if (error.name === 'AbortError') {
                console.log('Connection timed out - backend may be slow or not running');
            } else if (error instanceof TypeError && error.message.includes('fetch')) {
                console.log('Network error - backend likely not running on localhost');
            }
            
            return false;
        }
    }

    // Helper method to make API calls
    async makeRequest(endpoint, options = {}) {
        const url = `${this.baseURL}${endpoint}`;
        
        const defaultOptions = {
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'Authorization': this.token ? `Bearer ${this.token}` : ''
            },
            credentials: 'include' // Important for session-based authentication
        };

        const config = {
            ...defaultOptions,
            ...options,
            headers: {
                ...defaultOptions.headers,
                ...(options.headers || {})
            }
        };

        try {
            console.log('Making request to:', url);
            const response = await fetch(url, config);
            
            // Check if response is ok
            if (!response.ok) {
                const errorText = await response.text();
                console.error('API Error Response:', errorText);
                
                if (response.status === 401) {
                    this.logout();
                    throw new Error('Session expired. Please login again.');
                }
                
                let errorMessage = 'API request failed';
                try {
                    const errorJson = JSON.parse(errorText);
                    errorMessage = errorJson.message || errorMessage;
                } catch (jsonError) {
                    errorMessage = `Server error: ${response.status} ${response.statusText}`;
                }
                
                throw new Error(errorMessage);
            }
            
            // Try to parse JSON response
            const contentType = response.headers.get('content-type');
            if (contentType && contentType.includes('application/json')) {
                const data = await response.json();
                return data;
            } else {
                // If not JSON, return text
                const text = await response.text();
                console.warn('Non-JSON response received:', text);
                // Try to parse as JSON anyway (PHP might not set correct header)
                try {
                    return JSON.parse(text);
                } catch (e) {
                    throw new Error('Server returned non-JSON response');
                }
            }

        } catch (error) {
            console.error('API Error:', error);
            
            if (error instanceof TypeError && error.message.includes('fetch')) {
                throw new Error('Network error: Unable to connect to server. Please check if the backend is running.');
            }
            
            throw error;
        }
    }

    // Authentication methods
    async login(credentials) {
        const response = await this.makeRequest('/auth/login.php', {
            method: 'POST',
            body: JSON.stringify(credentials)
        });

        if (response.success) {
            this.token = response.data.token;
            this.user = response.data.user;
            // Clear logout flag on successful login
            localStorage.removeItem('user_logged_out');
        }

        return response;
    }

    logout() {
        // Clear API instance data
        this.token = null;
        this.user = null;
        
        // Clear all stored authentication data
        localStorage.removeItem('auth_token');
        localStorage.removeItem('user');
        window.tempAuthToken = null;
        window.tempAuthUser = null;
        
        // IMPORTANT: Set logout flag to prevent auto-login
        localStorage.setItem('user_logged_out', 'true');
        
        // Show logout notification
        if (typeof showNotification === 'function') {
            showNotification('Logged out successfully', 'success');
        }
        
        // Redirect to login page after a brief delay
        setTimeout(() => {
            window.location.href = '/swepgroup2/login.html';
        }, 1000);
    }

    // Dashboard methods - FIXED with correct endpoint
    async getDashboardData() {
        return await this.makeRequest('/dashboard/index.php');
    }

    // Patient methods - FIXED with correct endpoints
    async getPatients(params = {}) {
        const queryString = new URLSearchParams(params).toString();
        const endpoint = queryString ? `/patients/index.php?${queryString}` : '/patients/index.php';
        return await this.makeRequest(endpoint);
    }

    async addPatient(patientData) {
        return await this.makeRequest('/patients/index.php', {
            method: 'POST',
            body: JSON.stringify(patientData)
        });
    }

    async getPatientDetails(patientId) {
        return await this.makeRequest(`/patients/details.php?id=${patientId}`);
    }

    async updatePatient(patientId, patientData) {
        return await this.makeRequest(`/patients/update.php?id=${patientId}`, {
            method: 'PUT',
            body: JSON.stringify(patientData)
        });
    }

    // Appointment methods - FIXED with correct endpoints
    async getAppointments(params = {}) {
        const queryString = new URLSearchParams(params).toString();
        const endpoint = queryString ? `/appointments/index.php?${queryString}` : '/appointments/index.php';
        return await this.makeRequest(endpoint);
    }

    async addAppointment(appointmentData) {
        return await this.makeRequest('/appointments/index.php', {
            method: 'POST',
            body: JSON.stringify(appointmentData)
        });
    }

    async updateAppointment(appointmentId, updateData) {
        return await this.makeRequest(`/appointments/update.php?id=${appointmentId}`, {
            method: 'PUT',
            body: JSON.stringify(updateData)
        });
    }

    async deleteAppointment(appointmentId) {
        return await this.makeRequest(`/appointments/delete.php?id=${appointmentId}`, {
            method: 'DELETE'
        });
    }

    async getAvailableSlots(doctorId, date) {
        return await this.makeRequest(`/appointments/available-slots.php?doctor_id=${doctorId}&date=${date}`);
    }

    // Inventory methods - FIXED with correct endpoints
    async getInventory(params = {}) {
        const queryString = new URLSearchParams(params).toString();
        const endpoint = queryString ? `/inventory/index.php?${queryString}` : '/inventory/index.php';
        return await this.makeRequest(endpoint);
    }

    async addDrug(drugData) {
        return await this.makeRequest('/inventory/index.php', {
            method: 'POST',
            body: JSON.stringify(drugData)
        });
    }

    async updateStock(drugId, movementData) {
        return await this.makeRequest(`/inventory/update-stock.php?id=${drugId}`, {
            method: 'POST',
            body: JSON.stringify(movementData)
        });
    }

    async getStockMovements(drugId, params = {}) {
        const queryString = new URLSearchParams(params).toString();
        return await this.makeRequest(`/inventory/stock-movements.php?drug_id=${drugId}&${queryString}`);
    }

    // Referral methods - FIXED with correct endpoints
    async getReferrals(params = {}) {
        const queryString = new URLSearchParams(params).toString();
        const endpoint = queryString ? `/referrals/index.php?${queryString}` : '/referrals/index.php';
        return await this.makeRequest(endpoint);
    }

    async addReferral(referralData) {
        return await this.makeRequest('/referrals/index.php', {
            method: 'POST',
            body: JSON.stringify(referralData)
        });
    }

    async updateReferral(referralId, updateData) {
        return await this.makeRequest(`/referrals/update.php?id=${referralId}`, {
            method: 'PUT',
            body: JSON.stringify(updateData)
        });
    }

    async getReferralDetails(referralId) {
        return await this.makeRequest(`/referrals/details.php?id=${referralId}`);
    }

    // User methods - FIXED with correct endpoints
    async getDoctors() {
        return await this.makeRequest('/users/doctors.php');
    }

    async getProfile() {
        return await this.makeRequest('/auth/profile.php');
    }

    async updateProfile(profileData) {
        return await this.makeRequest('/auth/profile.php', {
            method: 'PUT',
            body: JSON.stringify(profileData)
        });
    }

    async changePassword(passwordData) {
        return await this.makeRequest('/auth/change-password.php', {
            method: 'POST',
            body: JSON.stringify(passwordData)
        });
    }
}

// Initialize API instance
const api = new HealthCentreAPI();

// Data management variables
let patients = [];
let appointments = [];
let inventory = [];
let referrals = [];
let doctors = [];

// ENHANCED: Load data with better error handling and fallback strategy
async function loadData() {
    try {
        showLoading(true);
        console.log('=== STARTING DATA LOAD PROCESS ===');
        
        // Step 1: Test backend connection with detailed logging
        console.log('Step 1: Testing backend connection...');
        const isConnected = await api.testConnection();
        console.log('Backend connection result:', isConnected);
        
        if (!isConnected) {
            console.log('Backend not available, loading demo data...');
            loadDemoData();
            showLoading(false);
            return;
        }
        
        console.log('Backend is available! Attempting to load real data...');
        
        // Step 2: Try to load dashboard data
        let backendDataLoaded = false;
        
        try {
            console.log('Step 2: Loading dashboard data...');
            const dashboardData = await api.getDashboardData();
            console.log('Dashboard response:', dashboardData);
            
            if (dashboardData && dashboardData.success !== false) {
                updateDashboardStats(dashboardData);
                backendDataLoaded = true;
                console.log('✓ Dashboard data loaded successfully');
            } else {
                throw new Error('Dashboard data unavailable or failed');
            }
        } catch (dashError) {
            console.log('✗ Dashboard API failed:', dashError.message);
            
            // If it's an authentication error, don't load demo data
            if (dashError.message.includes('Session expired') || dashError.message.includes('Authentication')) {
                showError('Please login to access the dashboard');
                showLoading(false);
                return;
            }
            
            // If backend is available but dashboard fails, still try other endpoints
            console.log('Dashboard failed but backend is available, trying other endpoints...');
        }

        // Step 3: Try to load doctors (this is often a simpler endpoint to test)
        try {
            console.log('Step 3: Loading doctors data...');
            const doctorsData = await api.getDoctors();
            console.log('Doctors response:', doctorsData);
            
            if (doctorsData && Array.isArray(doctorsData.data)) {
                doctors = doctorsData.data;
                populateDoctorSelects();
                backendDataLoaded = true;
                console.log('✓ Doctors data loaded successfully');
            } else if (doctorsData && Array.isArray(doctorsData)) {
                doctors = doctorsData;
                populateDoctorSelects();
                backendDataLoaded = true;
                console.log('✓ Doctors data loaded successfully (direct array)');
            } else {
                throw new Error('Invalid doctors data format');
            }
        } catch (doctorError) {
            console.log('✗ Doctors API failed:', doctorError.message);
        }

        // Step 4: Decide what to do based on results
        if (backendDataLoaded) {
            console.log('✓ Backend data partially or fully loaded');
            showNotification('Connected to backend server successfully!', 'success');
            
            // Load demo data as fallback for failed endpoints
            if (!doctors.length) {
                console.log('Loading demo doctors as fallback...');
                doctors = [
                    { id: 1, full_name: 'Dr. Adeoye', specialization: 'General Medicine' },
                    { id: 2, full_name: 'Dr. Ogundimu', specialization: 'Internal Medicine' },
                    { id: 3, full_name: 'Dr. Sanni', specialization: 'General Practice' }
                ];
                populateDoctorSelects();
            }
            
        } else {
            console.log('✗ Backend available but no data could be loaded, using demo data');
            loadDemoData();
            showNotification('Backend server found but data unavailable. Using demo data.', 'warning');
        }

        showLoading(false);
        console.log('=== DATA LOAD PROCESS COMPLETED ===');
        
    } catch (error) {
        showLoading(false);
        console.error('=== DATA LOAD PROCESS FAILED ===');
        console.error('Final error:', error);
        
        // If it's an authentication error, don't load demo data
        if (error.message.includes('Session expired') || error.message.includes('Authentication')) {
            showError('Please login to access the dashboard');
            return;
        }
        
        console.log('Loading demo data as final fallback...');
        loadDemoData();
        showError('Backend connection failed. Using demo data.');
    }
}

// Enhanced demo data function with better logging
function loadDemoData() {
    console.log('=== LOADING DEMO DATA ===');
    
    // Demo data that matches your PHP backend structure
    patients = [
        {
            patient_id: 'P001',
            full_name: 'Adebayo Olumide',
            email: 'adebayo.o@student.lautech.edu.ng',
            matric_number: 'CSC/19/001',
            department: 'Computer Science',
            blood_type: 'O+',
            last_visit: '2025-08-01',
            status: 'Active'
        },
        {
            patient_id: 'P002',
            full_name: 'Fatima Ibrahim',
            email: 'fatima.i@student.lautech.edu.ng',
            matric_number: 'ENG/20/045',
            department: 'Engineering',
            blood_type: 'A+',
            last_visit: '2025-07-28',
            status: 'Active'
        },
        {
            patient_id: 'P003',
            full_name: 'Abiola Temitope',
            email: 'abiola.t@student.lautech.edu.ng',
            matric_number: 'MED/21/078',
            department: 'Medicine',
            blood_type: 'B+',
            last_visit: '2025-08-03',
            status: 'Active'
        }
    ];

    appointments = [
        {
            appointment_id: 'A001',
            patient_name: 'Adebayo Olumide',
            appointment_date: '2025-08-07',
            appointment_time: '09:00',
            type: 'General Consultation',
            doctor_name: 'Dr. Adeoye',
            status: 'Scheduled'
        },
        {
            appointment_id: 'A002',
            patient_name: 'Fatima Ibrahim',
            appointment_date: '2025-08-07',
            appointment_time: '10:30',
            type: 'Follow-up',
            doctor_name: 'Dr. Ogundimu',
            status: 'Confirmed'
        },
        {
            appointment_id: 'A003',
            patient_name: 'Abiola Temitope',
            appointment_date: '2025-08-08',
            appointment_time: '14:00',
            type: 'Check-up',
            doctor_name: 'Dr. Sanni',
            status: 'Scheduled'
        }
    ];

    inventory = [
        {
            drug_id: 'D001',
            name: 'Paracetamol 500mg',
            category: 'Analgesic',
            current_stock: 150,
            min_stock_level: 50,
            expiry_date: '2026-12-31',
            supplier: 'PharmaCorp Ltd',
            stock_status: 'In Stock'
        },
        {
            drug_id: 'D002',
            name: 'Amoxicillin 250mg',
            category: 'Antibiotic',
            current_stock: 25,
            min_stock_level: 30,
            expiry_date: '2025-11-15',
            supplier: 'MedSupply Nigeria',
            stock_status: 'Low Stock'
        }
    ];

    referrals = [
        {
            referral_id: 'R001',
            patient_name: 'Adebayo Olumide',
            referred_to_hospital: 'LAUTECH Teaching Hospital',
            referred_to_department: 'Cardiology',
            reason: 'Heart palpitations - ECG required',
            referral_date: '2025-08-05',
            status: 'Pending',
            urgency: 'Normal'
        },
        {
            referral_id: 'R002',
            patient_name: 'Fatima Ibrahim',
            referred_to_hospital: 'Bowen University Teaching Hospital',
            referred_to_department: 'Orthopedics',
            reason: 'Suspected fracture - X-ray needed',
            referral_date: '2025-08-04',
            status: 'Completed',
            urgency: 'High'
        }
    ];

    doctors = [
        { id: 1, full_name: 'Dr. Adeoye', specialization: 'General Medicine' },
        { id: 2, full_name: 'Dr. Ogundimu', specialization: 'Internal Medicine' },
        { id: 3, full_name: 'Dr. Sanni', specialization: 'General Practice' },
        { id: 4, full_name: 'Dr. Adebayo', specialization: 'Emergency Medicine' }
    ];

    // Update dashboard with demo data
    updateDashboardStats({
        summary: {
            total_patients: patients.length,
            today_appointments: 2,
            low_stock_items: 1,
            pending_referrals: 1
        }
    });

    // Render tables
    renderPatientsTable(patients);
    renderAppointmentsTable(appointments);
    renderInventoryTable(inventory);
    renderReferralsTable(referrals);
    populateDoctorSelects();

    console.log('✓ Demo data loaded successfully');
    console.log('✓ Patients:', patients.length);
    console.log('✓ Appointments:', appointments.length);
    console.log('✓ Inventory items:', inventory.length);
    console.log('✓ Referrals:', referrals.length);
    console.log('✓ Doctors:', doctors.length);
    console.log('=== DEMO DATA LOADING COMPLETED ===');
}

// Update dashboard function - flexible to handle different response formats
function updateDashboardStats(stats) {
    // Handle both direct stats and nested data.summary formats (matching your PHP response)
    const data = stats.data?.summary || stats.summary || stats;
    
    const elements = {
        'totalPatients': data.total_patients || stats.total_patients || patients.length,
        'todayAppointments': data.today_appointments || stats.today_appointments || 0,
        'lowStock': data.low_stock_items || stats.low_stock_items || 0,
        'pendingReferrals': data.pending_referrals || stats.pending_referrals || 0
    };

    Object.entries(elements).forEach(([id, value]) => {
        const element = document.getElementById(id);
        if (element) {
            element.textContent = value;
            console.log(`Updated ${id} to: ${value}`);
        }
    });
}

// Populate doctor selects
function populateDoctorSelects() {
    const selects = document.querySelectorAll('.doctor-select, select[name="doctor"]');
    selects.forEach(select => {
        select.innerHTML = '<option value="">Select Doctor</option>';
        doctors.forEach(doctor => {
            const option = `<option value="${doctor.id}">${doctor.full_name} - ${doctor.specialization || 'General'}</option>`;
            select.innerHTML += option;
        });
    });
    console.log('✓ Doctor selects populated with', doctors.length, 'doctors');
}

// Tab management
function showTab(tabName) {
    // Hide all tab contents
    const tabContents = document.querySelectorAll('.tab-content');
    tabContents.forEach(tab => tab.classList.remove('active'));

    // Remove active class from all nav tabs
    const navTabs = document.querySelectorAll('.nav-tab');
    navTabs.forEach(tab => tab.classList.remove('active'));

    // Show selected tab content
    document.getElementById(tabName).classList.add('active');

    // Add active class to clicked nav tab
    event.target.classList.add('active');

    // Load data for the selected tab
    switch(tabName) {
        case 'dashboard':
            loadData();
            break;
        case 'patients':
            loadPatientsTable();
            break;
        case 'appointments':
            loadAppointmentsTable();
            populatePatientSelect();
            break;
        case 'inventory':
            loadInventoryTable();
            break;
        case 'referrals':
            loadReferralsTable();
            break;
    }
}

// Patients functions
async function loadPatientsTable() {
    try {
        showLoading(true);
        const response = await api.getPatients();
        
        if (response && (response.success !== false)) {
            // Handle different response formats
            const patientsData = response.data?.patients || response.patients || response;
            if (Array.isArray(patientsData)) {
                patients = patientsData;
                renderPatientsTable(patients);
            } else {
                throw new Error('Invalid patients data format');
            }
        }
        showLoading(false);
    } catch (error) {
        showLoading(false);
        console.log('Using existing patients data');
        renderPatientsTable(patients);
    }
}

function renderPatientsTable(patientsData) {
    const tbody = document.getElementById('patientsTableBody');
    if (!tbody) return;
    
    tbody.innerHTML = '';

    patientsData.forEach(patient => {
        const row = `
            <tr>
                <td>${patient.patient_id}</td>
                <td><strong>${patient.full_name}</strong><br><small>${patient.email}</small></td>
                <td>${patient.matric_number}</td>
                <td>${patient.department}</td>
                <td>${patient.blood_type || 'N/A'}</td>
                <td>${patient.last_visit ? formatDate(patient.last_visit) : 'Never'}</td>
                <td><span class="status-badge status-${patient.status.toLowerCase()}">${patient.status}</span></td>
                <td>
                    <div class="action-buttons">
                        <button class="btn btn-primary btn-sm" onclick="viewPatient('${patient.patient_id}')">View</button>
                        <button class="btn btn-warning btn-sm" onclick="editPatient('${patient.patient_id}')">Edit</button>
                    </div>
                </td>
            </tr>
        `;
        tbody.innerHTML += row;
    });
}

// Appointments functions
async function loadAppointmentsTable() {
    try {
        showLoading(true);
        const response = await api.getAppointments();
        
        if (response && (response.success !== false)) {
            const appointmentsData = response.data?.appointments || response.appointments || response;
            if (Array.isArray(appointmentsData)) {
                appointments = appointmentsData;
                renderAppointmentsTable(appointments);
            } else {
                throw new Error('Invalid appointments data format');
            }
        }
        showLoading(false);
    } catch (error) {
        showLoading(false);
        console.log('Using existing appointments data');
        renderAppointmentsTable(appointments);
    }
}

function renderAppointmentsTable(appointmentsData) {
    const tbody = document.getElementById('appointmentsTableBody');
    if (!tbody) return;
    
    tbody.innerHTML = '';

    appointmentsData.forEach(appointment => {
        const row = `
            <tr>
                <td>${appointment.appointment_id}</td>
                <td><strong>${appointment.patient_name}</strong></td>
                <td>${formatDate(appointment.appointment_date)}</td>
                <td>${appointment.appointment_time}</td>
                <td>${appointment.type}</td>
                <td>${appointment.doctor_name || 'Not assigned'}</td>
                <td><span class="status-badge status-${appointment.status.toLowerCase().replace(' ', '-')}">${appointment.status}</span></td>
                <td>
                    <div class="action-buttons">
                        <button class="btn btn-success btn-sm" onclick="confirmAppointment('${appointment.appointment_id}')">Confirm</button>
                        <button class="btn btn-danger btn-sm" onclick="cancelAppointment('${appointment.appointment_id}')">Cancel</button>
                    </div>
                </td>
            </tr>
        `;
        tbody.innerHTML += row;
    });
}

// Inventory functions
async function loadInventoryTable() {
    try {
        showLoading(true);
        const response = await api.getInventory();
        
        if (response && (response.success !== false)) {
            const inventoryData = response.data?.inventory || response.inventory || response;
            if (Array.isArray(inventoryData)) {
                inventory = inventoryData;
                renderInventoryTable(inventory);
            } else {
                throw new Error('Invalid inventory data format');
            }
        }
        showLoading(false);
    } catch (error) {
        showLoading(false);
        console.log('Using existing inventory data');
        renderInventoryTable(inventory);
    }
}

function renderInventoryTable(inventoryData) {
    const tbody = document.getElementById('inventoryTableBody');
    if (!tbody) return;
    
    tbody.innerHTML = '';

    inventoryData.forEach(item => {
        const isLowStock = item.stock_status === 'Low Stock' || item.current_stock <= item.min_stock_level;
        const statusClass = isLowStock ? 'status-low-stock' : 'status-in-stock';
        const statusText = item.stock_status || (isLowStock ? 'Low Stock' : 'In Stock');

        const row = `
            <tr>
                <td>${item.drug_id}</td>
                <td><strong>${item.name}</strong><br><small>${item.supplier}</small></td>
                <td>${item.category}</td>
                <td>${item.current_stock}</td>
                <td>${item.min_stock_level}</td>
                <td>${formatDate(item.expiry_date)}</td>
                <td><span class="status-badge ${statusClass}">${statusText}</span></td>
                <td>
                    <div class="action-buttons">
                        <button class="btn btn-primary btn-sm" onclick="updateStock('${item.drug_id}')">Update</button>
                        <button class="btn btn-warning btn-sm" onclick="editDrug('${item.drug_id}')">Edit</button>
                    </div>
                </td>
            </tr>
        `;
        tbody.innerHTML += row;
    });
}

// Referrals functions
async function loadReferralsTable() {
    try {
        showLoading(true);
        const response = await api.getReferrals();
        
        if (response && (response.success !== false)) {
            const referralsData = response.data?.referrals || response.referrals || response;
            if (Array.isArray(referralsData)) {
                referrals = referralsData;
                renderReferralsTable(referrals);
            } else {
                throw new Error('Invalid referrals data format');
            }
        }
        showLoading(false);
    } catch (error) {
        showLoading(false);
        console.log('Using existing referrals data');
        renderReferralsTable(referrals);
    }
}

function renderReferralsTable(referralsData) {
    const tbody = document.getElementById('referralsTableBody');
    if (!tbody) return;
    
    tbody.innerHTML = '';

    referralsData.forEach(referral => {
        const urgencyBadge = getUrgencyBadge(referral.urgency);
        
        const row = `
            <tr>
                <td>${referral.referral_id}</td>
                <td><strong>${referral.patient_name}</strong><br><small>${referral.reason}</small></td>
                <td>${referral.referred_to_hospital}</td>
                <td>${referral.referred_to_department}</td>
                <td>${formatDate(referral.referral_date)}</td>
                <td>${urgencyBadge}</td>
                <td><span class="status-badge status-${referral.status.toLowerCase()}">${referral.status}</span></td>
                <td>
                    <div class="action-buttons">
                        <button class="btn btn-success btn-sm" onclick="updateReferralStatus('${referral.referral_id}', 'Completed')">Complete</button>
                        <button class="btn btn-primary btn-sm" onclick="viewReferral('${referral.referral_id}')">View</button>
                    </div>
                </td>
            </tr>
        `;
        tbody.innerHTML += row;
    });
}

// Modal functions
function showAddPatientModal() {
    document.getElementById('addPatientModal').style.display = 'block';
}

function showAddAppointmentModal() {
    populatePatientSelect();
    document.getElementById('addAppointmentModal').style.display = 'block';
}

function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
}

// Populate patient select for appointments
function populatePatientSelect() {
    const select = document.getElementById('appointmentPatientSelect');
    if (!select) return;
    
    select.innerHTML = '<option value="">Select Patient</option>';
    
    patients.forEach(patient => {
        const option = `<option value="${patient.patient_id}">${patient.full_name} (${patient.matric_number})</option>`;
        select.innerHTML += option;
    });
}

// Action functions
function confirmAppointment(appointmentId) {
    const appointment = appointments.find(a => a.appointment_id === appointmentId);
    if (appointment) {
        appointment.status = 'Confirmed';
        renderAppointmentsTable(appointments);
        showSuccess('Appointment confirmed successfully!');
    }
}

function cancelAppointment(appointmentId) {
    if (confirm('Are you sure you want to cancel this appointment?')) {
        const index = appointments.findIndex(a => a.appointment_id === appointmentId);
        if (index > -1) {
            appointments.splice(index, 1);
            renderAppointmentsTable(appointments);
            showSuccess('Appointment cancelled successfully!');
        }
    }
}

function updateStock(drugId) {
    const drug = inventory.find(d => d.drug_id === drugId);
    if (drug) {
        const newStock = prompt(`Current stock: ${drug.current_stock}\nEnter new stock quantity:`, drug.current_stock);
        if (newStock !== null && !isNaN(newStock) && newStock >= 0) {
            drug.current_stock = parseInt(newStock);
            drug.stock_status = drug.current_stock <= drug.min_stock_level ? 'Low Stock' : 'In Stock';
            renderInventoryTable(inventory);
            showSuccess('Stock updated successfully!');
        }
    }
}

function updateReferralStatus(referralId, newStatus) {
    const referral = referrals.find(r => r.referral_id === referralId);
    if (referral) {
        referral.status = newStatus;
        renderReferralsTable(referrals);
        showSuccess(`Referral status updated to: ${newStatus}`);
    }
}

// Search functions
function searchPatients(searchTerm) {
    const filtered = patients.filter(patient => 
        patient.full_name.toLowerCase().includes(searchTerm.toLowerCase()) ||
        patient.matric_number.toLowerCase().includes(searchTerm.toLowerCase()) ||
        patient.department.toLowerCase().includes(searchTerm.toLowerCase())
    );
    renderPatientsTable(filtered);
}

function searchAppointments(searchTerm) {
    const filtered = appointments.filter(appointment => 
        appointment.patient_name.toLowerCase().includes(searchTerm.toLowerCase()) ||
        (appointment.doctor_name && appointment.doctor_name.toLowerCase().includes(searchTerm.toLowerCase())) ||
        appointment.type.toLowerCase().includes(searchTerm.toLowerCase())
    );
    renderAppointmentsTable(filtered);
}

function searchInventory(searchTerm) {
    const filtered = inventory.filter(item => 
        item.name.toLowerCase().includes(searchTerm.toLowerCase()) ||
        item.category.toLowerCase().includes(searchTerm.toLowerCase()) ||
        (item.supplier && item.supplier.toLowerCase().includes(searchTerm.toLowerCase()))
    );
    renderInventoryTable(filtered);
}

function searchReferrals(searchTerm) {
    const filtered = referrals.filter(referral => 
        referral.patient_name.toLowerCase().includes(searchTerm.toLowerCase()) ||
        referral.referred_to_hospital.toLowerCase().includes(searchTerm.toLowerCase()) ||
        referral.referred_to_department.toLowerCase().includes(searchTerm.toLowerCase())
    );
    renderReferralsTable(filtered);
}

// Drug and Referral modal functions
function showAddDrugModal() {
    // Create modal if it doesn't exist
    let modal = document.getElementById('addDrugModal');
    if (!modal) {
        createAddDrugModal();
        modal = document.getElementById('addDrugModal');
    }
    modal.style.display = 'block';
}

function showAddReferralModal() {
    // Populate patient select first
    populatePatientSelect();
    
    // Create modal if it doesn't exist
    let modal = document.getElementById('addReferralModal');
    if (!modal) {
        createAddReferralModal();
        modal = document.getElementById('addReferralModal');
    }
    modal.style.display = 'block';
}

// Create Add Drug Modal dynamically
function createAddDrugModal() {
    const modalHTML = `
        <div id="addDrugModal" class="modal">
            <div class="modal-content">
                <div class="modal-header">
                    <h3>Add New Drug</h3>
                    <span class="close" onclick="closeModal('addDrugModal')">&times;</span>
                </div>
                <form id="addDrugForm" class="modal-form">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="drugName">Drug Name *</label>
                            <input type="text" id="drugName" name="drugName" required 
                                   placeholder="e.g., Paracetamol 500mg">
                        </div>
                        <div class="form-group">
                            <label for="drugCategory">Category *</label>
                            <select id="drugCategory" name="category" required>
                                <option value="">Select Category</option>
                                <option value="Analgesic">Analgesic</option>
                                <option value="Antibiotic">Antibiotic</option>
                                <option value="Antiviral">Antiviral</option>
                                <option value="Antifungal">Antifungal</option>
                                <option value="Anti-inflammatory">Anti-inflammatory</option>
                                <option value="Antihistamine">Antihistamine</option>
                                <option value="Antacid">Antacid</option>
                                <option value="Vitamin">Vitamin/Supplement</option>
                                <option value="First Aid">First Aid</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="initialStock">Initial Stock *</label>
                            <input type="number" id="initialStock" name="initialStock" required min="0" 
                                   placeholder="e.g., 100">
                        </div>
                        <div class="form-group">
                            <label for="minStockLevel">Minimum Stock Level *</label>
                            <input type="number" id="minStockLevel" name="minStockLevel" required min="1" 
                                   placeholder="e.g., 20">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="drugSupplier">Supplier</label>
                            <input type="text" id="drugSupplier" name="supplier" 
                                   placeholder="e.g., PharmaCorp Ltd">
                        </div>
                        <div class="form-group">
                            <label for="expiryDate">Expiry Date *</label>
                            <input type="date" id="expiryDate" name="expiryDate" required>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="drugDescription">Description/Notes</label>
                        <textarea id="drugDescription" name="description" rows="3" 
                                  placeholder="Additional notes about the drug, usage instructions, etc."></textarea>
                    </div>
                    
                    <div class="modal-actions">
                        <button type="button" class="btn btn-secondary" onclick="closeModal('addDrugModal')">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add Drug</button>
                    </div>
                </form>
            </div>
        </div>
    `;
    
    document.body.insertAdjacentHTML('beforeend', modalHTML);
    
    // Add form submission handler
    document.getElementById('addDrugForm').addEventListener('submit', handleAddDrugSubmission);
}

// Create Add Referral Modal dynamically
function createAddReferralModal() {
    const modalHTML = `
        <div id="addReferralModal" class="modal">
            <div class="modal-content">
                <div class="modal-header">
                    <h3>Create New Referral</h3>
                    <span class="close" onclick="closeModal('addReferralModal')">&times;</span>
                </div>
                <form id="addReferralForm" class="modal-form">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="referralPatientSelect">Patient *</label>
                            <select id="referralPatientSelect" name="patientId" required>
                                <option value="">Select Patient</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="urgencyLevel">Urgency Level *</label>
                            <select id="urgencyLevel" name="urgency" required>
                                <option value="">Select Urgency</option>
                                <option value="Low">Low - Routine</option>
                                <option value="Normal">Normal - Standard</option>
                                <option value="High">High - Urgent</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="referredToHospital">Referred to Hospital *</label>
                            <select id="referredToHospital" name="hospital" required>
                                <option value="">Select Hospital</option>
                                <option value="LAUTECH Teaching Hospital">LAUTECH Teaching Hospital</option>
                                <option value="Bowen University Teaching Hospital">Bowen University Teaching Hospital</option>
                                <option value="Ladoke Akintola University Teaching Hospital">Ladoke Akintola University Teaching Hospital</option>
                                <option value="General Hospital Ogbomoso">General Hospital Ogbomoso</option>
                                <option value="Baptist Medical Centre">Baptist Medical Centre</option>
                                <option value="Other">Other (specify in notes)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="referredToDepartment">Department/Specialty *</label>
                            <select id="referredToDepartment" name="department" required>
                                <option value="">Select Department</option>
                                <option value="Cardiology">Cardiology</option>
                                <option value="Dermatology">Dermatology</option>
                                <option value="Emergency Medicine">Emergency Medicine</option>
                                <option value="Endocrinology">Endocrinology</option>
                                <option value="Gastroenterology">Gastroenterology</option>
                                <option value="General Surgery">General Surgery</option>
                                <option value="Neurology">Neurology</option>
                                <option value="Obstetrics & Gynecology">Obstetrics & Gynecology</option>
                                <option value="Ophthalmology">Ophthalmology</option>
                                <option value="Orthopedics">Orthopedics</option>
                                <option value="Pediatrics">Pediatrics</option>
                                <option value="Psychiatry">Psychiatry</option>
                                <option value="Radiology">Radiology</option>
                                <option value="Urology">Urology</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="referralReason">Reason for Referral *</label>
                        <textarea id="referralReason" name="reason" rows="3" required 
                                  placeholder="Describe the medical condition, symptoms, or reason for referral..."></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label for="referralNotes">Additional Notes</label>
                        <textarea id="referralNotes" name="notes" rows="2" 
                                  placeholder="Any additional information, current medications, test results, etc."></textarea>
                    </div>
                    
                    <div class="modal-actions">
                        <button type="button" class="btn btn-secondary" onclick="closeModal('addReferralModal')">Cancel</button>
                        <button type="submit" class="btn btn-primary">Create Referral</button>
                    </div>
                </form>
            </div>
        </div>
    `;
    
    document.body.insertAdjacentHTML('beforeend', modalHTML);
    
    // Populate patient select in referral modal
    populateReferralPatientSelect();
    
    // Add form submission handler
    document.getElementById('addReferralForm').addEventListener('submit', handleAddReferralSubmission);
}

// Handle Add Drug Form Submission
async function handleAddDrugSubmission(e) {
    e.preventDefault();
    
    const formData = new FormData(e.target);
    const drugData = {
        name: formData.get('drugName'),
        category: formData.get('category'),
        current_stock: parseInt(formData.get('initialStock')),
        min_stock_level: parseInt(formData.get('minStockLevel')),
        supplier: formData.get('supplier') || 'Not specified',
        expiry_date: formData.get('expiryDate'),
        description: formData.get('description') || '',
        batch_number: 'BATCH-' + Date.now(), // Generate batch number
        unit_cost: 0 // Default, can be updated later
    };

    try {
        showLoading(true);
        const response = await api.addDrug(drugData);
        
        if (response.success !== false) {
            closeModal('addReferralModal');
            e.target.reset();
            showSuccess('Drug added to inventory successfully!');
            loadInventoryTable();
        } else {
            throw new Error(response.message || 'Failed to add drug');
        }
    } catch (error) {
        console.log('API failed, adding to demo data:', error);
        
        // Fallback to local demo data
        const newDrug = {
            drug_id: 'D' + String(inventory.length + 1).padStart(3, '0'),
            name: formData.get('drugName'),
            category: formData.get('category'),
            current_stock: parseInt(formData.get('initialStock')),
            min_stock_level: parseInt(formData.get('minStockLevel')),
            supplier: formData.get('supplier') || 'Not specified',
            expiry_date: formData.get('expiryDate'),
            stock_status: parseInt(formData.get('initialStock')) <= parseInt(formData.get('minStockLevel')) ? 'Low Stock' : 'In Stock'
        };
        
        inventory.push(newDrug);
        renderInventoryTable(inventory);
        closeModal('addDrugModal');
        e.target.reset();
        showSuccess('Drug added to inventory successfully (demo mode)!');
    }
    
    showLoading(false);
}

// Handle Add Referral Form Submission
async function handleAddReferralSubmission(e) {
    e.preventDefault();
    
    const formData = new FormData(e.target);
    const patientId = formData.get('patientId');
    const patient = patients.find(p => p.patient_id === patientId);
    
    const referralData = {
        patient_id: patientId,
        referred_to_hospital: formData.get('hospital'),
        referred_to_department: formData.get('department'),
        reason: formData.get('reason'),
        urgency: formData.get('urgency'),
        notes: formData.get('notes') || '',
        referral_date: new Date().toISOString().split('T')[0],
        status: 'Pending'
    };

    try {
        showLoading(true);
        const response = await api.addReferral(referralData);
        
        if (response.success !== false) {
            closeModal('addReferralModal');
            e.target.reset();
            showSuccess('Referral created successfully!');
            loadReferralsTable();
        } else {
            throw new Error(response.message || 'Failed to create referral');
        }
    } catch (error) {
        console.log('API failed, adding to demo data:', error);
        
        // Fallback to local demo data
        const newReferral = {
            referral_id: 'R' + String(referrals.length + 1).padStart(3, '0'),
            patient_name: patient ? patient.full_name : 'Unknown Patient',
            referred_to_hospital: formData.get('hospital'),
            referred_to_department: formData.get('department'),
            reason: formData.get('reason'),
            urgency: formData.get('urgency'),
            referral_date: new Date().toISOString().split('T')[0],
            status: 'Pending'
        };
        
        referrals.push(newReferral);
        renderReferralsTable(referrals);
        closeModal('addReferralModal');
        e.target.reset();
        showSuccess('Referral created successfully (demo mode)!');
    }
    
    showLoading(false);
}

// Populate patient select in referral modal
function populateReferralPatientSelect() {
    const select = document.getElementById('referralPatientSelect');
    if (!select) return;
    
    select.innerHTML = '<option value="">Select Patient</option>';
    
    patients.forEach(patient => {
        const option = `<option value="${patient.patient_id}">${patient.full_name} (${patient.matric_number})</option>`;
        select.innerHTML += option;
    });
}

// Utility functions
function showLoading(show) {
    const spinner = document.getElementById('loadingSpinner');
    if (spinner) {
        spinner.style.display = show ? 'block' : 'none';
    }
}

function showSuccess(message) {
    showNotification(message, 'success');
}

function showError(message) {
    showNotification(message, 'error');
}

function showNotification(message, type) {
    const notification = document.createElement('div');
    notification.className = `alert alert-${type === 'success' ? 'success' : type === 'warning' ? 'warning' : 'danger'}`;
    notification.style.cssText = `
        position: fixed;
        top: 20px;
        right: 20px;
        z-index: 9999;
        max-width: 400px;
        animation: slideIn 0.3s ease-out;
        padding: 15px;
        border-radius: 5px;
        background: ${type === 'success' ? '#d4edda' : type === 'warning' ? '#fff3cd' : '#f8d7da'};
        color: ${type === 'success' ? '#155724' : type === 'warning' ? '#856404' : '#721c24'};
        border: 1px solid ${type === 'success' ? '#c3e6cb' : type === 'warning' ? '#ffeaa7' : '#f5c6cb'};
    `;
    notification.textContent = message;

    document.body.appendChild(notification);

    setTimeout(() => {
        notification.style.animation = 'slideOut 0.3s ease-out';
        setTimeout(() => {
            if (notification.parentNode) {
                notification.parentNode.removeChild(notification);
            }
        }, 300);
    }, 5000);
}

function getUrgencyBadge(urgency) {
    const urgencyClasses = {
        'High': 'status-urgent',
        'Normal': 'status-moderate', 
        'Low': 'status-normal'
    };
    const className = urgencyClasses[urgency] || 'status-normal';
    return `<span class="status-badge ${className}">${urgency}</span>`;
}

function formatDate(dateString) {
    if (!dateString) return 'N/A';
    const date = new Date(dateString);
    return date.toLocaleDateString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric'
    });
}

// Placeholder functions
function viewPatient(patientId) {
    const patient = patients.find(p => p.patient_id === patientId);
    if (patient) {
        alert(`Patient Details:\n\nName: ${patient.full_name}\nMatric: ${patient.matric_number}\nDepartment: ${patient.department}\nEmail: ${patient.email}\nBlood Type: ${patient.blood_type}\nLast Visit: ${formatDate(patient.last_visit)}`);
    }
}

function editPatient(patientId) {
    alert('Edit functionality would open a detailed form to modify patient information.');
}

function editDrug(drugId) {
    alert('Edit drug functionality would open a detailed form to modify drug information.');
}

function viewReferral(referralId) {
    const referral = referrals.find(r => r.referral_id === referralId);
    if (referral) {
        alert(`Referral Details:\n\nPatient: ${referral.patient_name}\nReferred to: ${referral.referred_to_hospital}\nDepartment: ${referral.referred_to_department}\nReason: ${referral.reason}\nDate: ${formatDate(referral.referral_date)}\nUrgency: ${referral.urgency}\nStatus: ${referral.status}`);
    }
}

// Form submission handlers
document.addEventListener('DOMContentLoaded', function() {
    // Initialize the application
    console.log('DOM loaded, initializing application...');
    loadData();
    
    // Add Patient Form Handler
    const patientForm = document.getElementById('addPatientForm');
    if (patientForm) {
        patientForm.addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const formData = new FormData(e.target);
            const nameParts = formData.get('name').split(' ');
            const patientData = {
                first_name: nameParts[0],
                last_name: nameParts.slice(1).join(' '),
                matric_number: formData.get('matric'),
                age: parseInt(formData.get('age')),
                gender: formData.get('gender'),
                phone: formData.get('phone'),
                email: formData.get('email'),
                department: formData.get('department'),
                blood_type: formData.get('bloodType'),
                allergies: formData.get('allergies') || 'None'
            };

            try {
                showLoading(true);
                const response = await api.addPatient(patientData);
                
                if (response.success !== false) {
                    closeModal('addPatientModal');
                    e.target.reset();
                    showSuccess('Patient added successfully!');
                    loadPatientsTable();
                } else {
                    throw new Error(response.message || 'Failed to add patient');
                }
            } catch (error) {
                // Fallback to local demo data
                const newPatient = {
                    patient_id: 'P' + String(patients.length + 1).padStart(3, '0'),
                    full_name: formData.get('name'),
                    matric_number: formData.get('matric'),
                    department: formData.get('department'),
                    blood_type: formData.get('bloodType'),
                    email: formData.get('email'),
                    last_visit: new Date().toISOString().split('T')[0],
                    status: 'Active'
                };
                
                patients.push(newPatient);
                renderPatientsTable(patients);
                closeModal('addPatientModal');
                e.target.reset();
                showSuccess('Patient added successfully (demo mode)!');
            }
            
            showLoading(false);
        });
    }

    // Add Appointment Form Handler
    const appointmentForm = document.getElementById('addAppointmentForm');
    if (appointmentForm) {
        appointmentForm.addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const formData = new FormData(e.target);
            const patientId = formData.get('patientId');
            const patient = patients.find(p => p.patient_id === patientId);

            const appointmentData = {
                patient_id: patientId,
                appointment_date: formData.get('date'),
                appointment_time: formData.get('time'),
                type: formData.get('type'),
                doctor_id: parseInt(formData.get('doctor')),
                notes: formData.get('notes') || ''
            };

            try {
                showLoading(true);
                const response = await api.addAppointment(appointmentData);
                
                if (response.success !== false) {
                    closeModal('addAppointmentModal');
                    e.target.reset();
                    showSuccess('Appointment scheduled successfully!');
                    loadAppointmentsTable();
                } else {
                    throw new Error(response.message || 'Failed to schedule appointment');
                }
            } catch (error) {
                // Fallback to local demo data
                const selectedDoctor = doctors.find(d => d.id == formData.get('doctor'));
                const newAppointment = {
                    appointment_id: 'A' + String(appointments.length + 1).padStart(3, '0'),
                    patient_name: patient ? patient.full_name : 'Unknown Patient',
                    appointment_date: formData.get('date'),
                    appointment_time: formData.get('time'),
                    type: formData.get('type'),
                    doctor_name: selectedDoctor ? selectedDoctor.full_name : 'Unknown Doctor',
                    status: 'Scheduled'
                };

                appointments.push(newAppointment);
                renderAppointmentsTable(appointments);
                closeModal('addAppointmentModal');
                e.target.reset();
                showSuccess('Appointment scheduled successfully (demo mode)!');
            }
            
            showLoading(false);
        });
    }
    
    // Add CSS animations for notifications and modal styles
    const style = document.createElement('style');
    style.textContent = `
        @keyframes slideIn {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }
        
        @keyframes slideOut {
            from {
                transform: translateX(0);
                opacity: 1;
            }
            to {
                transform: translateX(100%);
                opacity: 0;
            }
        }
        
        #loadingSpinner {
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            z-index: 9999;
            background: rgba(0,0,0,0.8);
            color: white;
            padding: 20px;
            border-radius: 10px;
            display: none;
        }
        
        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
            backdrop-filter: blur(2px);
        }
        
        .modal-content {
            background-color: #fefefe;
            margin: 2% auto;
            padding: 0;
            border: none;
            border-radius: 12px;
            width: 90%;
            max-width: 600px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
            animation: modalSlideIn 0.3s ease-out;
        }
        
        @keyframes modalSlideIn {
            from {
                transform: translateY(-50px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }
        
        .modal-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px 25px;
            border-radius: 12px 12px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .modal-header h3 {
            margin: 0;
            font-size: 1.4rem;
            font-weight: 600;
        }
        
        .close {
            color: rgba(255,255,255,0.8);
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            transition: color 0.3s ease;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            background: rgba(255,255,255,0.1);
        }
        
        .close:hover,
        .close:focus {
            color: white;
            background: rgba(255,255,255,0.2);
        }
        
        .modal-form {
            padding: 25px;
        }
        
        .form-row {
            display: flex;
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .form-row .form-group {
            flex: 1;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #333;
            font-size: 0.95rem;
        }
        
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e1e5e9;
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
            background: #fff;
        }
        
        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        
        .form-group textarea {
            resize: vertical;
            min-height: 100px;
        }
        
        .form-group input[type="date"] {
            min-width: 150px;
        }
        
        .modal-actions {
            display: flex;
            gap: 12px;
            justify-content: flex-end;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #eee;
        }
        
        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 1rem;
            font-weight: 600;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 100px;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }
        
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        
        .btn-secondary:hover {
            background: #5a6268;
            transform: translateY(-2px);
        }
        
        .btn-success {
            background: #28a745;
            color: white;
        }
        
        .btn-success:hover {
            background: #218838;
        }
        
        .btn-warning {
            background: #ffc107;
            color: #212529;
        }
        
        .btn-warning:hover {
            background: #e0a800;
        }
        
        .btn-danger {
            background: #dc3545;
            color: white;
        }
        
        .btn-danger:hover {
            background: #c82333;
        }
        
        .status-badge {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: bold;
        }
        
        .status-active { background: rgba(39, 174, 96, 0.1); color: #27ae60; }
        .status-scheduled { background: rgba(52, 152, 219, 0.1); color: #3498db; }
        .status-confirmed { background: rgba(39, 174, 96, 0.1); color: #27ae60; }
        .status-pending { background: rgba(243, 156, 18, 0.1); color: #f39c12; }
        .status-completed { background: rgba(39, 174, 96, 0.1); color: #27ae60; }
        .status-in-stock { background: rgba(39, 174, 96, 0.1); color: #27ae60; }
        .status-low-stock { background: rgba(231, 76, 60, 0.1); color: #e74c3c; }
        .status-urgent { background: rgba(231, 76, 60, 0.1); color: #e74c3c; }
        .status-moderate { background: rgba(243, 156, 18, 0.1); color: #f39c12; }
        .status-normal { background: rgba(39, 174, 96, 0.1); color: #27ae60; }
        
        .action-buttons {
            display: flex;
            gap: 5px;
            flex-wrap: wrap;
        }
        
        .btn-sm {
            padding: 4px 8px;
            font-size: 12px;
        }
        
        /* Responsive modal design */
        @media (max-width: 768px) {
            .modal-content {
                width: 95%;
                margin: 5% auto;
            }
            
            .form-row {
                flex-direction: column;
                gap: 0;
            }
            
            .modal-actions {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
            }
        }
        
        /* Form validation styles */
        .form-group input:invalid,
        .form-group select:invalid,
        .form-group textarea:invalid {
            border-color: #dc3545;
        }
        
        .form-group input:valid,
        .form-group select:valid,
        .form-group textarea:valid {
            border-color: #28a745;
        }
        
        /* Placeholder text styling */
        ::placeholder {
            color: #6c757d;
            opacity: 0.7;
        }
        
        /* Custom scrollbar for modal */
        .modal-content::-webkit-scrollbar {
            width: 8px;
        }
        
        .modal-content::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 4px;
        }
        
        .modal-content::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 4px;
        }
        
        .modal-content::-webkit-scrollbar-thumb:hover {
            background: #a1a1a1;
        }
    `;
    document.head.appendChild(style);

    // Add loading spinner
    const spinner = document.createElement('div');
    spinner.id = 'loadingSpinner';
    spinner.innerHTML = 'Loading...';
    document.body.appendChild(spinner);

    // Set minimum date for appointments to today
    const dateInputs = document.querySelectorAll('input[type="date"]');
    const today = new Date().toISOString().split('T')[0];
    dateInputs.forEach(input => {
        input.min = today;
    });

    // Close modals when clicking outside
    window.addEventListener('click', function(e) {
        if (e.target.classList.contains('modal')) {
            e.target.style.display = 'none';
        }
    });
});

// ENHANCED LOGOUT FUNCTIONS - Prevents auto-login after logout

// Global logout function for HTML onclick handlers
function logout(skipConfirm = false) {
    if (!skipConfirm && !window.confirm('Are you sure you want to logout?')) {
        return;
    }
    
    try {
        // Clear any application data
        if (typeof patients !== 'undefined') patients = [];
        if (typeof appointments !== 'undefined') appointments = [];
        if (typeof inventory !== 'undefined') inventory = [];
        if (typeof referrals !== 'undefined') referrals = [];
        if (typeof doctors !== 'undefined') doctors = [];
        
        // Clear API data
        if (typeof api !== 'undefined' && api) {
            api.token = null;
            api.user = null;
        }
        
        // Clear all stored authentication
        localStorage.removeItem('auth_token');
        localStorage.removeItem('user');
        window.tempAuthToken = null;
        window.tempAuthUser = null;
        
        // CRITICAL: Set logout flag to prevent auto-login on next visit
        localStorage.setItem('user_logged_out', 'true');
        
        // Show logout message
        if (typeof showNotification === 'function') {
            showNotification('Logged out successfully', 'success');
        } else {
            console.log('Logged out successfully');
        }
        
        // Redirect after a short delay to show the message
        setTimeout(() => {
            window.location.href = '/swepgroup2/login.html';
        }, 1000);
        
    } catch (error) {
        console.error('Logout error:', error);
        // Force redirect even if there's an error
        localStorage.setItem('user_logged_out', 'true'); // Still set the flag
        window.location.href = '/swepgroup2/login.html';
    }
}

// Logout with API call (if your backend supports logout endpoint)
async function logoutWithAPI() {
    try {
        // Optional: Call logout endpoint if your backend has one
        if (typeof api !== 'undefined' && api) {
            await api.makeRequest('/auth/logout.php', {
                method: 'POST'
            });
        }
    } catch (error) {
        console.log('Logout API call failed (this is usually fine):', error);
    } finally {
        // Always perform local logout regardless of API response
        logout(true); // Skip confirmation since user already initiated logout
    }
}

// Emergency logout (clears everything)
function emergencyLogout() {
    // Nuclear option - clear everything
    localStorage.clear();
    sessionStorage.clear();
    
    // Set the logout flag
    localStorage.setItem('user_logged_out', 'true');
    
    // Clear window variables
    if (typeof window.tempAuthToken !== 'undefined') window.tempAuthToken = null;
    if (typeof window.tempAuthUser !== 'undefined') window.tempAuthUser = null;
    
    // Redirect immediately
    window.location.href = '/swepgroup2/login.html';
}

// DEBUGGING FUNCTIONS - Add these to help troubleshoot

// Test backend connectivity manually
async function testBackendConnection() {
    console.log('=== MANUAL BACKEND CONNECTION TEST ===');
    
    const endpoints = [
        '/dashboard/index.php',
        '/patients/index.php', 
        '/users/doctors.php',
        '/auth/profile.php'
    ];
    
    for (const endpoint of endpoints) {
        try {
            const url = `${api.baseURL}${endpoint}`;
            console.log(`Testing: ${url}`);
            
            const response = await fetch(url, {
                method: 'GET',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'include',
                signal: AbortSignal.timeout(3000)
            });
            
            console.log(`${endpoint}: Status ${response.status} - ${response.ok ? 'OK' : 'Failed'}`);
            
            if (response.ok || response.status === 401) {
                const text = await response.text();
                console.log(`Sample response: ${text.substring(0, 200)}...`);
            }
            
        } catch (error) {
            console.log(`${endpoint}: ERROR - ${error.message}`);
        }
    }
    
    console.log('=== CONNECTION TEST COMPLETED ===');
}

// Force reload data from backend
async function forceBackendReload() {
    console.log('=== FORCING BACKEND DATA RELOAD ===');
    showLoading(true);
    
    try {
        // Test connection first
        const isConnected = await api.testConnection();
        console.log('Backend connected:', isConnected);
        
        if (isConnected) {
            // Try to load each endpoint individually
            const endpoints = ['dashboard', 'patients', 'appointments', 'inventory', 'referrals'];
            
            for (const endpoint of endpoints) {
                try {
                    console.log(`Loading ${endpoint}...`);
                    switch(endpoint) {
                        case 'dashboard':
                            const dashData = await api.getDashboardData();
                            console.log('Dashboard data:', dashData);
                            updateDashboardStats(dashData);
                            break;
                        case 'patients':
                            const patData = await api.getPatients();
                            console.log('Patients data:', patData);
                            break;
                        case 'appointments':
                            const appData = await api.getAppointments();
                            console.log('Appointments data:', appData);
                            break;
                        case 'inventory':
                            const invData = await api.getInventory();
                            console.log('Inventory data:', invData);
                            break;
                        case 'referrals':
                            const refData = await api.getReferrals();
                            console.log('Referrals data:', refData);
                            break;
                    }
                    console.log(`✓ ${endpoint} loaded successfully`);
                } catch (error) {
                    console.log(`✗ ${endpoint} failed:`, error.message);
                }
            }
        } else {
            console.log('Backend not available, loading demo data');
            loadDemoData();
        }
    } catch (error) {
        console.error('Force reload failed:', error);
        loadDemoData();
    }
    
    showLoading(false);
    console.log('=== FORCE RELOAD COMPLETED ===');
}

// Helper functions for debugging and management
window.checkLogoutStatus = () => {
    console.log('=== LOGOUT STATUS DEBUG ===');
    console.log('user_logged_out flag:', localStorage.getItem('user_logged_out'));
    console.log('auth_token:', localStorage.getItem('auth_token'));
    console.log('user data:', localStorage.getItem('user'));
    console.log('window.tempAuthToken:', window.tempAuthToken);
    console.log('window.tempAuthUser:', window.tempAuthUser);
    console.log('========================');
};

// Expose debugging functions globally
window.testBackendConnection = testBackendConnection;
window.forceBackendReload = forceBackendReload;
window.forceLogout = emergencyLogout;

// Helper function to clear logout flag (use this in your login success handler)
function clearLogoutFlag() {
    localStorage.removeItem('user_logged_out');
}

// Additional debugging - check if your PHP files exist
async function checkPHPFiles() {
    console.log('=== CHECKING PHP FILES ===');
    
    const files = [
        'http://localhost/swepgroup2/api/dashboard/index.php',
        'http://localhost/swepgroup2/api/patients/index.php',
        'http://localhost/swepgroup2/api/appointments/index.php',
        'http://localhost/swepgroup2/api/inventory/index.php',
        'http://localhost/swepgroup2/api/referrals/index.php',
        'http://localhost/swepgroup2/api/users/doctors.php'
    ];
    
    for (const file of files) {
        try {
            const response = await fetch(file, { 
                method: 'HEAD',
                signal: AbortSignal.timeout(2000)
            });
            console.log(`${file}: ${response.status} - ${response.status === 404 ? 'NOT FOUND' : 'EXISTS'}`);
        } catch (error) {
            console.log(`${file}: ERROR - ${error.message}`);
        }
    }
    
    console.log('=== PHP FILES CHECK COMPLETED ===');
}

window.checkPHPFiles = checkPHPFiles;