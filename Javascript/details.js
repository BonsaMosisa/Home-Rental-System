function toggleBookmark() {
  const bookmarkBtn = document.getElementById("bookmarkBtn");
  bookmarkBtn.classList.toggle("active");

  if (bookmarkBtn.classList.contains("active")) {
    bookmarkBtn.innerHTML = '<i class="fas fa-bookmark"></i>';
    // Save to localStorage
    localStorage.setItem("mainPropertyBookmarked", "true");
  } else {
    bookmarkBtn.innerHTML = '<i class="far fa-bookmark"></i>';
    // Remove from localStorage
    localStorage.removeItem("mainPropertyBookmarked");
  }
}

// Check if main property is bookmarked on page load
document.addEventListener("DOMContentLoaded", function () {
  if (localStorage.getItem("mainPropertyBookmarked") === "true") {
    document.getElementById("bookmarkBtn").classList.add("active");
    document.getElementById("bookmarkBtn").innerHTML =
      '<i class="fas fa-bookmark"></i>';
  }

  // Check for bookmarked properties
  const bookmarkedProperties = JSON.parse(
    localStorage.getItem("bookmarkedProperties") || "[]"
  );
  bookmarkedProperties.forEach((id) => {
    const btn = document.querySelector(
      `.property-bookmark[data-property-id="${id}"]`
    );
    if (btn) {
      btn.classList.add("active");
      btn.innerHTML = '<i class="fas fa-bookmark"></i>';
    }
  });
});

// Property bookmark functionality
function togglePropertyBookmark(btn) {
  btn.classList.toggle("active");

  // Initialize property ID if not exists
  if (!btn.dataset.propertyId) {
    btn.dataset.propertyId =
      "property-" + Math.random().toString(36).substr(2, 9);
  }

  const propertyId = btn.dataset.propertyId;
  let bookmarkedProperties = JSON.parse(
    localStorage.getItem("bookmarkedProperties") || "[]"
  );

  if (btn.classList.contains("active")) {
    btn.innerHTML = '<i class="fas fa-bookmark"></i>';
    // Add to bookmarked properties if not already there
    if (!bookmarkedProperties.includes(propertyId)) {
      bookmarkedProperties.push(propertyId);
      localStorage.setItem(
        "bookmarkedProperties",
        JSON.stringify(bookmarkedProperties)
      );
    }
  } else {
    btn.innerHTML = '<i class="far fa-bookmark"></i>';
    // Remove from bookmarked properties
    bookmarkedProperties = bookmarkedProperties.filter(
      (id) => id !== propertyId
    );
    localStorage.setItem(
      "bookmarkedProperties",
      JSON.stringify(bookmarkedProperties)
    );
  }
}
mainImageContainer.addEventListener("mousemove", (e) => {
  const containerRect = mainImageContainer.getBoundingClientRect();
  const x = e.clientX - containerRect.left;
  const y = e.clientY - containerRect.top;

  // Show zoom area only when mouse is over the image
  zoomArea.style.display = "block";
  zoomArea.style.left = `${x - 50}px`;
  zoomArea.style.top = `${y - 50}px`;

  // Calculate background position for zoom effect
  const bgPosX = (x / containerRect.width) * 100;
  const bgPosY = (y / containerRect.height) * 100;

  // Apply zoom effect
  zoomArea.style.backgroundImage = `url(${mainImage.src})`;
  zoomArea.style.backgroundSize = `${containerRect.width * 2}px ${
    containerRect.height * 2
  }px`;
  zoomArea.style.backgroundPosition = `${bgPosX}% ${bgPosY}%`;
});

mainImageContainer.addEventListener("mouseleave", () => {
  zoomArea.style.display = "none";
});
function changeMainImage(src, clickedThumbnail) {
  document.getElementById("mainImage").src = src;

  // Remove active class from all thumbnails
  const thumbnails = document.querySelectorAll(".thumbnail");
  thumbnails.forEach((thumb) => thumb.classList.remove("active"));

  // Add active class to clicked thumbnail
  clickedThumbnail.classList.add("active");
}

// Change main image when thumbnail is clicked
function changeMainImage(src, clickedThumbnail) {
  document.getElementById("mainImage").src = src;

  // Remove active class from all thumbnails
  const thumbnails = document.querySelectorAll(".thumbnail");
  thumbnails.forEach((thumb) => thumb.classList.remove("active"));

  // Add active class to clicked thumbnail
  clickedThumbnail.classList.add("active");
}

// Enhanced hover zoom effect
const mainImageContainer = document.getElementById("mainImageContainer");
const mainImage = document.getElementById("mainImage");
const zoomArea = document.getElementById("zoomArea");

// Owner contact functions
function callOwner() {
  alert("Calling property owner at +251 91 234 5678");
}

function messageOwner() {
  alert("Opening message dialog for the property owner");
}

// Initialize map with precise location
// Initialize map with precise location
function initMap() {
  // Check if map container exists
  if (!document.getElementById("propertyMap")) {
    console.error("Map container not found");
    return;
  }

  // Coordinates for Bole, Addis Ababa (example)
  const propertyLocation = [8.9806, 38.7998];

  // Create map centered on property location
  const map = L.map("propertyMap").setView(propertyLocation, 15);

  // Add OpenStreetMap tiles
  L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
    attribution:
      '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
    maxZoom: 19,
  }).addTo(map);

  // Add marker for property location
  L.marker(propertyLocation)
    .addTo(map)
    .bindPopup("Property Location<br>Bole Subcity, Addis Ababa")
    .openPopup();

  // Add circle to show approximate area
  L.circle(propertyLocation, {
    color: "#1a237e",
    fillColor: "#3949ab",
    fillOpacity: 0.3,
    radius: 200,
  }).addTo(map);
}

// Initialize map when page loads
document.addEventListener("DOMContentLoaded", function () {
  initMap();
});

// Initialize map when page loads
window.onload = initMap;
