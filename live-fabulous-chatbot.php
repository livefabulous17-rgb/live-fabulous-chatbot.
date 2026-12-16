
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Live Fabulous AI Voice Agent</title>

<style>
* {
  box-sizing: border-box;
}

body {
  font-family: Arial, sans-serif;
  background: #f8f5f0;
  margin: 0;
  padding: 30px 15px;
  text-align: center;
}

.container {
  max-width: 650px;
  margin: 20px auto;
  background: white;
  padding: 35px;
  border-radius: 16px;
  box-shadow: 0 5px 25px rgba(0,0,0,0.06);
}

h1 {
  color: #4b0132;
  font-size: 36px;
}

h3 {
  color: #2b2b2b;
}

#status {
  color: #4b0132;
  font-weight: bold;
  margin: 25px 0;
}

button {
  background: #4b0132;
  color: white;
  border: none;
  padding: 15px 30px;
  border-radius: 8px;
  cursor: pointer;
  font-size: 16px;
  margin: 8px;
}

button:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.secondary {
  background: #2b2b2b;
}

.result {
  background: #f8f5f0;
  padding: 18px;
  border-radius: 10px;
  min-height: 55px;
  line-height: 1.6;
  color: #2b2b2b;
}

.footer {
  margin-top: 30px;
  color: #777;
  font-size: 13px;
}
</style>
</head>

<body>

<div class="container">

<h1>Live Fabulous</h1>

<h3>AI Client Relationship Assistant</h3>

<p id="status">Ready to talk</p>

<button id="talkButton" onclick="startListening()">
Start Talking
</button>

<button class="secondary" onclick="stopAgent()">
Stop
</button>

<h3>You said:</h3>
<p class="result" id="userText">Waiting for your voice...</p>

<h3>Agent:</h3>
<p class="result" id="agentText">
Namaste! Live Fabulous mein aapka swagat hai.
Main aapki interior design requirement samajhne mein madad karunga.
</p>

<div class="footer">
Live Fabulous – Redefining Interiors
</div>

</div>

<script>

let recognition = null;
let isListening = false;
let isStarting = false;

const statusText = document.getElementById("status");
const userText = document.getElementById("userText");
const agentText = document.getElementById("agentText");
const talkButton = document.getElementById("talkButton");

const SpeechRecognition =
  window.SpeechRecognition ||
  window.webkitSpeechRecognition;

// Browser compatibility check

if (!SpeechRecognition) {

  statusText.innerText =
    "Speech recognition supported nahi hai. Updated Google Chrome use karein.";

  talkButton.disabled = true;

} else {

  recognition = new SpeechRecognition();

  recognition.lang = "hi-IN";
  recognition.continuous = false;
  recognition.interimResults = false;
  recognition.maxAlternatives = 1;

  recognition.onstart = function() {

    isStarting = false;
    isListening = true;

    talkButton.disabled = true;

    statusText.innerText =
      "Listening... Ab boliye.";

  };

  recognition.onresult = function(event) {

    const text = event.results[0][0].transcript;

    userText.innerText = text;

    const message = text.toLowerCase();

    let reply =
      "Thank you! Kya aap Gurgaon mein apne ghar ka interior karwana chahte hain?";

    if (
      message.includes("kitchen") ||
      message.includes("रसोई")
    ) {

      reply =
        "Certainly! Aap modular kitchen banwana chahte hain ya complete kitchen redesign?";

    }

    else if (
      message.includes("budget") ||
      message.includes("बजट")
    ) {

      reply =
        "Aapka approximate project budget kya hai? Main aapki requirement note kar sakta hoon.";

    }

    else if (
      message.includes("complete") ||
      message.includes("पूरा")
    ) {

      reply =
        "Wonderful! Aapki property Gurgaon mein kis sector ya society mein hai?";

    }

    else if (
      message.includes("bedroom") ||
      message.includes("बेडरूम")
    ) {

      reply =
        "Aapki property 2 BHK hai, 3 BHK hai ya 4 BHK?";

    }

    else if (
      message.includes("hello") ||
      message.includes("नमस्ते")
    ) {

      reply =
        "Namaste! Live Fabulous mein aapka swagat hai. Aap kis type ka interior design karwana chahte hain?";

    }

    agentText.innerText = reply;

    speak(reply);

  };

  recognition.onerror = function(event) {

    isStarting = false;
    isListening = false;

    talkButton.disabled = false;

    statusText.innerText =
      "Recognition error: " + event.error;

  };

  recognition.onend = function() {

    isStarting = false;
    isListening = false;

    talkButton.disabled = false;

    if (
      statusText.innerText === "Listening... Ab boliye."
    ) {

      statusText.innerText =
        "Ready to talk. Dobara click karein.";

    }

  };

}

// Start microphone

function startListening() {

  if (!recognition) return;

  if (isListening || isStarting) {

    statusText.innerText =
      "Microphone already active hai. Please boliye.";

    return;

  }

  window.speechSynthesis.cancel();

  isStarting = true;
  talkButton.disabled = true;

  statusText.innerText =
    "Starting microphone...";

  try {

    recognition.start();

  } catch(error) {

    isStarting = false;
    talkButton.disabled = false;

    statusText.innerText =
      "Start error: " + error.message;

  }

}

// Agent voice

function speak(text) {

  if (!("speechSynthesis" in window)) {

    statusText.innerText =
      "Voice output browser mein supported nahi hai.";

    return;

  }

  window.speechSynthesis.cancel();

  const speech = new SpeechSynthesisUtterance(text);

  speech.lang = "hi-IN";
  speech.rate = 0.9;
  speech.pitch = 1;

  speech.onstart = function() {

    statusText.innerText =
      "Live Fabulous Agent is speaking...";

  };

  speech.onend = function() {

    statusText.innerText =
      "Ready to talk. Dobara click karein.";

  };

  speech.onerror = function() {

    statusText.innerText =
      "Voice playback error. Browser audio check karein.";

  };

  window.speechSynthesis.speak(speech);

}

// Stop everything

function stopAgent() {

  if (recognition && (isListening || isStarting)) {

    recognition.abort();

  }

  window.speechSynthesis.cancel();

  isListening = false;
  isStarting = false;

  talkButton.disabled = false;

  statusText.innerText =
    "Agent stopped. Ready to talk.";

}

</script>

</body>
</html>
