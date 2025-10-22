/**
 * Dynamic Schedule Management JavaScript
 * Handles AJAX interactions for schedule management
 */

class DynamicScheduleManager {
    constructor() {
        this.apiBase = 'api/schedule_api.php';
        this.init();
    }
    
    init() {
        this.bindEvents();
        this.loadScheduleStats();
    }
    
    bindEvents() {
        // Schedule type change handler
        document.addEventListener('change', (e) => {
            if (e.target.name === 'schedule_type') {
                this.updateScheduleConfig(e.target.value);
            }
        });
        
        // Recipient type change handler
        document.addEventListener('change', (e) => {
            if (e.target.name === 'recipient_type') {
                this.toggleRecipientOptions(e.target.value);
            }
        });
        
        // Schedule config change handler
        document.addEventListener('change', (e) => {
            if (e.target.closest('.schedule-config')) {
                this.updateNextRunTime();
            }
        });
    }
    
    async loadScheduleStats() {
        try {
            const response = await this.apiCall('GET', 'schedule_stats');
            if (response.success) {
                this.updateStatsDisplay(response.data);
            }
        } catch (error) {
            console.error('Failed to load schedule stats:', error);
        }
    }
    
    updateStatsDisplay(stats) {
        const elements = {
            'total-schedules': stats.total_schedules,
            'active-schedules': stats.active_schedules,
            'paused-schedules': stats.paused_schedules,
            'successful-runs': stats.successful_runs
        };
        
        Object.entries(elements).forEach(([id, value]) => {
            const element = document.getElementById(id);
            if (element) {
                element.textContent = value;
            }
        });
    }
    
    updateScheduleConfig(scheduleType) {
        // Hide all config sections
        document.querySelectorAll('.config-section').forEach(section => {
            section.classList.remove('active');
        });
        
        // Show relevant config section
        const activeSection = document.getElementById(scheduleType + 'Config');
        if (activeSection) {
            activeSection.classList.add('active');
        }
        
        // Update next run time
        this.updateNextRunTime();
    }
    
    toggleRecipientOptions(recipientType) {
        const classSelection = document.getElementById('classSelection');
        const contactSelection = document.getElementById('contactSelection');
        
        if (classSelection) classSelection.style.display = recipientType === 'class' ? 'block' : 'none';
        if (contactSelection) contactSelection.style.display = recipientType === 'selected' ? 'block' : 'none';
    }
    
    async updateNextRunTime() {
        const scheduleType = document.querySelector('select[name="schedule_type"]')?.value;
        if (!scheduleType || scheduleType === 'one_time') return;
        
        const config = this.getScheduleConfig();
        
        try {
            const response = await this.apiCall('GET', 'next_run_time', {
                schedule_type: scheduleType,
                config: JSON.stringify(config)
            });
            
            if (response.success) {
                this.displayNextRunTime(response.next_run_time);
            }
        } catch (error) {
            console.error('Failed to calculate next run time:', error);
        }
    }
    
    getScheduleConfig() {
        const config = {};
        const configSection = document.querySelector('.config-section.active');
        
        if (configSection) {
            const inputs = configSection.querySelectorAll('input, select');
            inputs.forEach(input => {
                if (input.name && input.name.startsWith('schedule_config[')) {
                    const key = input.name.match(/schedule_config\[([^\]]+)\]/)[1];
                    config[key] = input.value;
                }
            });
        }
        
        return config;
    }
    
    displayNextRunTime(nextRunTime) {
        let displayElement = document.getElementById('nextRunTimeDisplay');
        if (!displayElement) {
            displayElement = document.createElement('div');
            displayElement.id = 'nextRunTimeDisplay';
            displayElement.className = 'alert alert-info mt-2';
            
            const configSection = document.querySelector('.config-section.active');
            if (configSection) {
                configSection.appendChild(displayElement);
            }
        }
        
        const date = new Date(nextRunTime);
        displayElement.innerHTML = `
            <i class="fas fa-clock me-2"></i>
            <strong>Next run:</strong> ${date.toLocaleString()}
        `;
    }
    
    async createTemplate(formData) {
        try {
            const response = await this.apiCall('POST', 'create_template', formData);
            return response;
        } catch (error) {
            console.error('Failed to create template:', error);
            return { success: false, error: error.message };
        }
    }
    
    async createSchedule(templateId, scheduleName, scheduleConfig = {}) {
        try {
            const response = await this.apiCall('POST', 'create_schedule', {
                template_id: templateId,
                schedule_name: scheduleName,
                schedule_config: scheduleConfig
            });
            return response;
        } catch (error) {
            console.error('Failed to create schedule:', error);
            return { success: false, error: error.message };
        }
    }
    
    async updateSchedule(scheduleId, updateData) {
        try {
            const response = await this.apiCall('PUT', 'update_schedule', {
                schedule_id: scheduleId,
                update_data: updateData
            });
            return response;
        } catch (error) {
            console.error('Failed to update schedule:', error);
            return { success: false, error: error.message };
        }
    }
    
    async toggleSchedule(scheduleId, status) {
        try {
            const response = await this.apiCall('PUT', 'toggle_schedule', {
                schedule_id: scheduleId,
                status: status
            });
            return response;
        } catch (error) {
            console.error('Failed to toggle schedule:', error);
            return { success: false, error: error.message };
        }
    }
    
    async cancelSchedule(scheduleId) {
        try {
            const response = await this.apiCall('DELETE', 'cancel_schedule', {
                schedule_id: scheduleId
            });
            return response;
        } catch (error) {
            console.error('Failed to cancel schedule:', error);
            return { success: false, error: error.message };
        }
    }
    
    async addRecipients(scheduleId, recipientType, recipientData) {
        try {
            const response = await this.apiCall('POST', 'add_recipients', {
                schedule_id: scheduleId,
                recipient_type: recipientType,
                recipient_data: recipientData
            });
            return response;
        } catch (error) {
            console.error('Failed to add recipients:', error);
            return { success: false, error: error.message };
        }
    }
    
    async removeRecipients(scheduleId, recipientIds) {
        try {
            const response = await this.apiCall('POST', 'remove_recipients', {
                schedule_id: scheduleId,
                recipient_ids: recipientIds
            });
            return response;
        } catch (error) {
            console.error('Failed to remove recipients:', error);
            return { success: false, error: error.message };
        }
    }
    
    async getScheduleDetails(scheduleId) {
        try {
            const response = await this.apiCall('GET', 'schedule_details', {
                schedule_id: scheduleId
            });
            return response;
        } catch (error) {
            console.error('Failed to get schedule details:', error);
            return { success: false, error: error.message };
        }
    }
    
    async apiCall(method, action, data = {}) {
        const url = new URL(this.apiBase, window.location.origin);
        url.searchParams.set('action', action);
        
        const options = {
            method: method,
            headers: {
                'Content-Type': 'application/json',
            }
        };
        
        if (method === 'GET') {
            Object.keys(data).forEach(key => {
                url.searchParams.set(key, data[key]);
            });
        } else {
            options.body = JSON.stringify(data);
        }
        
        const response = await fetch(url, options);
        
        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        
        return await response.json();
    }
    
    showNotification(message, type = 'success') {
        const alertClass = type === 'success' ? 'alert-success' : 'alert-danger';
        const icon = type === 'success' ? 'fa-check-circle' : 'fa-exclamation-triangle';
        
        const notification = document.createElement('div');
        notification.className = `alert ${alertClass} alert-dismissible fade show`;
        notification.innerHTML = `
            <i class="fas ${icon} me-2"></i>
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        `;
        
        // Insert at the top of the main content
        const mainContent = document.querySelector('.main-content');
        if (mainContent) {
            mainContent.insertBefore(notification, mainContent.firstChild);
        }
        
        // Auto-dismiss after 5 seconds
        setTimeout(() => {
            if (notification.parentNode) {
                notification.remove();
            }
        }, 5000);
    }
    
    showLoading(element) {
        if (element) {
            element.disabled = true;
            const originalText = element.innerHTML;
            element.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Loading...';
            element.dataset.originalText = originalText;
        }
    }
    
    hideLoading(element) {
        if (element && element.dataset.originalText) {
            element.disabled = false;
            element.innerHTML = element.dataset.originalText;
            delete element.dataset.originalText;
        }
    }
}

// Global functions for backward compatibility
function toggleRecipientOptions() {
    const recipientType = document.querySelector('select[name="recipient_type"]')?.value;
    if (window.scheduleManager) {
        window.scheduleManager.toggleRecipientOptions(recipientType);
    }
}

function toggleScheduleConfig() {
    const scheduleType = document.querySelector('select[name="schedule_type"]')?.value;
    if (window.scheduleManager) {
        window.scheduleManager.updateScheduleConfig(scheduleType);
    }
}

function viewScheduleDetails(scheduleId) {
    if (window.scheduleManager) {
        window.scheduleManager.getScheduleDetails(scheduleId).then(response => {
            if (response.success) {
                // Show schedule details in modal or new page
                console.log('Schedule details:', response.data);
                // Implementation for showing details
            } else {
                window.scheduleManager.showNotification(response.error, 'error');
            }
        });
    }
}

function editSchedule(scheduleId) {
    if (window.scheduleManager) {
        // Implementation for editing schedule
        console.log('Edit schedule:', scheduleId);
    }
}

function toggleSchedule(scheduleId, newStatus) {
    if (window.scheduleManager) {
        const action = newStatus === 'active' ? 'resume' : 'pause';
        if (confirm(`Are you sure you want to ${action} this schedule?`)) {
            window.scheduleManager.toggleSchedule(scheduleId, newStatus).then(response => {
                if (response.success) {
                    window.scheduleManager.showNotification(`Schedule ${action}d successfully`);
                    location.reload(); // Refresh to show updated status
                } else {
                    window.scheduleManager.showNotification(response.error, 'error');
                }
            });
        }
    }
}

function cancelSchedule(scheduleId) {
    if (window.scheduleManager) {
        if (confirm('Are you sure you want to cancel this schedule? This action cannot be undone.')) {
            window.scheduleManager.cancelSchedule(scheduleId).then(response => {
                if (response.success) {
                    window.scheduleManager.showNotification('Schedule cancelled successfully');
                    location.reload(); // Refresh to show updated status
                } else {
                    window.scheduleManager.showNotification(response.error, 'error');
                }
            });
        }
    }
}

// Initialize when DOM is loaded
document.addEventListener('DOMContentLoaded', function() {
    window.scheduleManager = new DynamicScheduleManager();
});
