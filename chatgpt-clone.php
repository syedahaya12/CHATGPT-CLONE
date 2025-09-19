<?php
// Set your Gemini API key as an environment variable or replace with your key
$GEMINI_API_KEY = "AIzaSyCS1xSEgDXOrtJuB4F1InEQOlP0nywNB3o"; // Replace with your actual key

session_start();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['message'])) {
    header('Content-Type: application/json');
    
    $currentTime = time();
    if (!isset($_SESSION['request_times'])) {
        $_SESSION['request_times'] = [];
    }
    
    $_SESSION['request_times'] = array_filter($_SESSION['request_times'], function($time) use ($currentTime) {
        return ($currentTime - $time) < 300; // 5 minutes
    });
    
    // Check if user has exceeded rate limit (reduced to 5 requests per 5 minutes)
    if (count($_SESSION['request_times']) >= 5) {
        $waitTime = 300 - ($currentTime - min($_SESSION['request_times']));
        echo json_encode(['error' => "Rate limit exceeded. Please wait {$waitTime} seconds before sending another message."]);
        exit;
    }
    
    if (!empty($_SESSION['request_times'])) {
        $lastRequest = max($_SESSION['request_times']);
        $timeSinceLastRequest = $currentTime - $lastRequest;
        if ($timeSinceLastRequest < 15) {
            $waitTime = 15 - $timeSinceLastRequest;
            echo json_encode(['error' => "Please wait {$waitTime} seconds between messages to avoid rate limits."]);
            exit;
        }
    }
    
    // Add current request time
    $_SESSION['request_times'][] = $currentTime;
    
    $userMessage = trim($_POST['message']);
    
    if (empty($userMessage)) {
        echo json_encode(['error' => 'Message cannot be empty']);
        exit;
    }
    
    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent?key=" . $GEMINI_API_KEY;
    
    $data = [
        'contents' => [
            [
                'parts' => [
                    ['text' => $userMessage]
                ]
            ]
        ],
        'generationConfig' => [
            'temperature' => 0.7,
            'topK' => 40,
            'topP' => 0.95,
            'maxOutputTokens' => 1024,
        ]
    ];
    
    sleep(2);
    
    // Initialize cURL
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
    ]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);
    
    if ($response === FALSE || !empty($curlError)) {
        echo json_encode(['error' => 'Network error: ' . ($curlError ?: 'Failed to connect to AI service')]);
        exit;
    }
    
    if ($httpCode === 429) {
        echo json_encode(['error' => 'API rate limit exceeded. Please wait 5-10 minutes before trying again. The free tier has strict limits.']);
        exit;
    } elseif ($httpCode === 403) {
        echo json_encode(['error' => 'API key is invalid or has insufficient permissions.']);
        exit;
    } elseif ($httpCode === 400) {
        echo json_encode(['error' => 'Bad request. Please check your message and try again.']);
        exit;
    } elseif ($httpCode !== 200) {
        echo json_encode(['error' => 'API error (HTTP ' . $httpCode . '): Please try again later.']);
        exit;
    }
    
    $responseData = json_decode($response, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        echo json_encode(['error' => 'Invalid JSON response from AI service']);
        exit;
    }
    
    if (isset($responseData['error'])) {
        $errorMessage = isset($responseData['error']['message']) ? $responseData['error']['message'] : 'Unknown API error';
        echo json_encode(['error' => 'API Error: ' . $errorMessage]);
        exit;
    }
    
    if (isset($responseData['candidates'][0]['content']['parts'][0]['text'])) {
        $aiResponse = $responseData['candidates'][0]['content']['parts'][0]['text'];
        echo json_encode(['response' => $aiResponse]);
    } else {
        echo json_encode(['error' => 'No response generated. The AI might be overloaded. Please try again.']);
    }
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ChatGPT Clone</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: #343541;
            color: #ffffff;
            height: 100vh;
            display: flex;
            flex-direction: column;
        }

        .header {
            background: #202123;
            padding: 1rem;
            text-align: center;
            border-bottom: 1px solid #4a4a4a;
        }

        .header h1 {
            font-size: 1.5rem;
            font-weight: 600;
        }

        .chat-container {
            flex: 1;
            display: flex;
            flex-direction: column;
            max-width: 800px;
            margin: 0 auto;
            width: 100%;
            padding: 0 1rem;
        }

        .messages {
            flex: 1;
            overflow-y: auto;
            padding: 2rem 0;
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }

        .message {
            display: flex;
            gap: 1rem;
            padding: 1.5rem;
            border-radius: 8px;
            line-height: 1.6;
        }

        .message.user {
            background: #444654;
            margin-left: 2rem;
        }

        .message.assistant {
            background: #343541;
            border: 1px solid #4a4a4a;
            margin-right: 2rem;
        }

        .message-avatar {
            width: 32px;
            height: 32px;
            border-radius: 4px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            flex-shrink: 0;
        }

        .user .message-avatar {
            background: #5436da;
        }

        .assistant .message-avatar {
            background: #10a37f;
        }

        .message-content {
            flex: 1;
            white-space: pre-wrap;
        }

        .input-container {
            padding: 1rem;
            background: #40414f;
            border-top: 1px solid #4a4a4a;
        }

        .input-form {
            display: flex;
            gap: 0.5rem;
            max-width: 800px;
            margin: 0 auto;
        }

        .message-input {
            flex: 1;
            background: #40414f;
            border: 1px solid #565869;
            border-radius: 8px;
            padding: 0.75rem 1rem;
            color: #ffffff;
            font-size: 1rem;
            resize: none;
            min-height: 44px;
            max-height: 120px;
        }

        .message-input:focus {
            outline: none;
            border-color: #10a37f;
        }

        .send-button {
            background: #10a37f;
            border: none;
            border-radius: 8px;
            padding: 0.75rem 1.5rem;
            color: white;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.2s;
        }

        .send-button:hover:not(:disabled) {
            background: #0d8f6f;
        }

        .send-button:disabled {
            background: #565869;
            cursor: not-allowed;
        }

        .loading {
            display: none;
            align-items: center;
            gap: 0.5rem;
            color: #888;
            font-style: italic;
        }

        .loading.show {
            display: flex;
        }

        .spinner {
            width: 16px;
            height: 16px;
            border: 2px solid #565869;
            border-top: 2px solid #10a37f;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .error {
            background: #f56565;
            color: white;
            padding: 1rem;
            border-radius: 8px;
            margin: 1rem 0;
            text-align: center;
        }

        @media (max-width: 768px) {
            .message.user {
                margin-left: 0;
            }
            
            .message.assistant {
                margin-right: 0;
            }
            
            .chat-container {
                padding: 0 0.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>ChatGPT Clone</h1>
    </div>

    <div class="chat-container">
        <div class="messages" id="messages">
            <div class="message assistant">
                <div class="message-avatar">AI</div>
                <div class="message-content">Hello! I'm your AI assistant. How can I help you today?</div>
            </div>
        </div>

        <div class="loading" id="loading">
            <div class="spinner"></div>
            <span>AI is thinking...</span>
        </div>
    </div>

    <div class="input-container">
        <form class="input-form" id="messageForm">
            <textarea 
                class="message-input" 
                id="messageInput" 
                placeholder="Type your message here..." 
                rows="1"
                required
            ></textarea>
            <button type="submit" class="send-button" id="sendButton">Send</button>
        </form>
    </div>

    <script>
        const messagesContainer = document.getElementById('messages');
        const messageForm = document.getElementById('messageForm');
        const messageInput = document.getElementById('messageInput');
        const sendButton = document.getElementById('sendButton');
        const loading = document.getElementById('loading');

        let requestTimes = JSON.parse(localStorage.getItem('requestTimes') || '[]');
        
        function updateRequestTimes() {
            const currentTime = Date.now();
            // Keep only requests from last 5 minutes
            requestTimes = requestTimes.filter(time => currentTime - time < 300000);
            localStorage.setItem('requestTimes', JSON.stringify(requestTimes));
        }
        
        function canMakeRequest() {
            updateRequestTimes();
            const currentTime = Date.now();
            
            // Check if we have too many requests in last 5 minutes
            if (requestTimes.length >= 5) {
                return false;
            }
            
            if (requestTimes.length > 0) {
                const lastRequest = Math.max(...requestTimes);
                if (currentTime - lastRequest < 15000) {
                    return false;
                }
            }
            
            return true;
        }

        console.log('[v0] ChatGPT Clone initialized');

        // Auto-resize textarea
        messageInput.addEventListener('input', function() {
            this.style.height = 'auto';
            this.style.height = Math.min(this.scrollHeight, 120) + 'px';
        });

        // Handle Enter key (Shift+Enter for new line)
        messageInput.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                messageForm.dispatchEvent(new Event('submit'));
            }
        });

        // Add message to chat
        function addMessage(content, isUser = false) {
            const messageDiv = document.createElement('div');
            messageDiv.className = `message ${isUser ? 'user' : 'assistant'}`;
            
            messageDiv.innerHTML = `
                <div class="message-avatar">${isUser ? 'You' : 'AI'}</div>
                <div class="message-content">${content}</div>
            `;
            
            messagesContainer.appendChild(messageDiv);
            messagesContainer.scrollTop = messagesContainer.scrollHeight;
        }

        // Show error message
        function showError(message) {
            console.log('[v0] Error:', message);
            const errorDiv = document.createElement('div');
            errorDiv.className = 'error';
            errorDiv.textContent = message;
            messagesContainer.appendChild(errorDiv);
            messagesContainer.scrollTop = messagesContainer.scrollHeight;
        }

        // Handle form submission
        messageForm.addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const message = messageInput.value.trim();
            if (!message) return;

            if (!canMakeRequest()) {
                showError('Please wait before sending another message. Free tier has strict rate limits (5 messages per 5 minutes, 15 seconds between messages).');
                return;
            }

            console.log('[v0] Sending message:', message);

            // Add user message
            addMessage(message, true);
            
            // Clear input and disable form
            messageInput.value = '';
            messageInput.style.height = 'auto';
            sendButton.disabled = true;
            loading.classList.add('show');

            try {
                requestTimes.push(Date.now());
                localStorage.setItem('requestTimes', JSON.stringify(requestTimes));
                
                // Send request to PHP backend
                const formData = new FormData();
                formData.append('message', message);
                
                const response = await fetch('', {
                    method: 'POST',
                    body: formData
                });

                console.log('[v0] Response status:', response.status);

                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }

                const data = await response.json();
                console.log('[v0] Response data:', data);

                if (data.error) {
                    showError(data.error);
                } else {
                    addMessage(data.response);
                    console.log('[v0] AI response added successfully');
                }
            } catch (error) {
                console.error('[v0] Fetch error:', error);
                showError('Failed to get response. Please check your internet connection and try again.');
            } finally {
                // Re-enable form
                sendButton.disabled = false;
                loading.classList.remove('show');
                messageInput.focus();
            }
        });

        // Focus input on load
        messageInput.focus();
    </script>
</body>
</html>
