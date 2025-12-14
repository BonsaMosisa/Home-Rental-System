<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Home Rental System - Registration</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="CSS/registeration.css" />
  <style>
    /* Modal Styles */
    .modal {
      display: none;
      position: fixed;
      z-index: 1000;
      left: 0;
      top: 0;
      width: 100%;
      height: 100%;
      overflow: auto;
      background-color: rgba(0, 0, 0, 0.5);
    }

    .modal-content {
      background-color: #fff;
      margin: 5% auto;
      padding: 20px;
      border-radius: 10px;
      box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
      width: 80%;
      max-width: 800px;
      max-height: 80vh;
      overflow-y: auto;
    }

    .close {
      color: #aaa;
      float: right;
      font-size: 28px;
      font-weight: bold;
      cursor: pointer;
    }

    .close:hover,
    .close:focus {
      color: #333;
      text-decoration: none;
    }

    .terms-content {
      margin-top: 20px;
    }

    .terms-content h3 {
      margin-top: 20px;
      color: #1a3c8f;
    }

    .terms-content h4 {
      margin-top: 15px;
      color: #333;
    }

    .terms-content p {
      margin: 10px 0;
    }

    .terms-content ul {
      margin: 10px 0;
      padding-left: 20px;
    }

    .terms-content li {
      margin-bottom: 5px;
    }
  </style>
</head>

<body>
  <div class="container">
    <div class="header">
      <h1>Create Your Account</h1>
      <p>
        Join our community to find your perfect home or responsible tenant
      </p>
    </div>

    <div class="registration-form">
      <div class="form-tabs">
        <div class="form-tab active" onclick="switchFormTab('tenant')">
          Tenant Registration
        </div>
        <div class="form-tab" onclick="switchFormTab('homeowner')">
          Homeowner Registration
        </div>
      </div>

      <!-- Tenant Registration Form -->
      <div id="tenant-form" class="form-content active">
        <form
          id="tenantRegistrationForm"
          method="post"
          action="Backend/register.php"
          enctype="multipart/form-data">
          <div class="form-section">
            <h3>Personal Information</h3>
            <div class="form-row">
              <div class="form-col">
                <div class="form-group">
                  <label for="t-first-name">First Name <span class="required">*</span></label>
                  <input
                    type="text"
                    id="t-first-name"
                    name="t-first-name"
                    required />
                  <div class="error-message">
                    Please enter your first name
                  </div>
                </div>
              </div>
              <div class="form-col">
                <div class="form-group">
                  <label for="t-last-name">Last Name <span class="required">*</span></label>
                  <input
                    type="text"
                    id="t-last-name"
                    name="t-last-name"
                    required />
                  <div class="error-message">Please enter your last name</div>
                </div>
              </div>
            </div>

            <div class="form-row">
              <div class="form-col">
                <div class="form-group">
                  <label for="t-dob">Date of Birth <span class="required">*</span></label>
                  <input type="date" id="t-dob" name="t-dob" required />
                  <div class="error-message">
                    Please enter your date of birth
                  </div>
                </div>
              </div>
              <div class="form-col">
                <div class="form-group">
                  <label for="t-gender">Gender <span class="required">*</span></label>
                  <select id="t-gender" name="t-gender" required>
                    <option value="">Select Gender</option>
                    <option value="male">Male</option>
                    <option value="female">Female</option>
                    <option value="other">Other</option>
                  </select>
                  <div class="error-message">Please select your gender</div>
                </div>
              </div>
            </div>

            <div class="form-row">
              <div class="form-col">
                <div class="form-group">
                  <label for="t-phone">Phone Number <span class="required">*</span></label>
                  <input type="tel" id="t-phone" name="t-phone" required />
                  <div class="error-message">
                    Please enter a valid phone number
                  </div>
                </div>
              </div>
              <div class="form-col">
                <div class="form-group">
                  <label for="t-email">Email Address <span class="required">*</span></label>
                  <input type="email" id="t-email" name="t-email" required />
                  <div class="error-message">
                    Please enter a valid email address
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div class="form-section">
            <h3>Identification Documents</h3>
            <div class="form-row">
              <div class="form-col">
                <div class="form-group">
                  <label for="t-id-type">ID Type <span class="required">*</span></label>
                  <select id="t-id-type" name="t-id-type" required>
                    <option value="">Select ID Type</option>
                    <option value="national">National ID</option>
                    <option value="passport">Passport</option>
                    <option value="driving">Driving License</option>
                  </select>
                  <div class="error-message">Please select your ID type</div>
                </div>
              </div>
              <div class="form-col">
                <div class="form-group">
                  <label for="t-id-number">ID Number <span class="required">*</span></label>
                  <input
                    type="text"
                    id="t-id-number"
                    name="t-id-number"
                    required />
                  <div class="error-message">Please enter your ID number</div>
                </div>
              </div>
            </div>

            <div class="form-group">
              <label>Upload ID Document (Front & Back)
                <span class="required">*</span></label>
              <div
                class="photo-upload"
                onclick="document.getElementById('t-id-front').click()">
                <div class="photo-upload-icon">📄</div>
                <p>Click to upload ID document photos</p>
                <small>Max file size: 5MB (JPEG, PNG, PDF)</small>
                <input
                  type="file"
                  id="t-id-front"
                  name="t-id-front"
                  accept="image/*,.pdf"
                  style="display: none"
                  required />
                <input
                  type="file"
                  id="t-id-back"
                  name="t-id-back"
                  accept="image/*,.pdf"
                  style="display: none" />
              </div>
              <div class="photo-preview" id="t-id-preview"></div>
            </div>

            <div class="form-group">
              <label>Upload Recent Photo (4×3)
                <span class="required">*</span></label>
              <div
                class="photo-upload"
                onclick="document.getElementById('t-photo').click()">
                <div class="photo-upload-icon">📷</div>
                <p>Click to upload your photo (4×3 aspect ratio)</p>
                <small>Max file size: 5MB (JPEG, PNG)</small>
                <input
                  type="file"
                  id="t-photo"
                  name="t-photo"
                  accept="image/*"
                  style="display: none"
                  required />
              </div>
              <div class="photo-preview" id="t-photo-preview"></div>
            </div>
          </div>

          <div class="form-section">
            <h3>Current Address</h3>
            <div class="form-row">
              <div class="form-col">
                <div class="form-group">
                  <label for="t-region">Region <span class="required">*</span></label>
                  <select id="t-region" name="t-region" required>
                    <option value="">Select Region</option>
                    <option value="addis">Addis Ababa</option>
                    <option value="oromia">Oromia</option>
                    <option value="amhara">Amhara</option>
                    <option value="tigray">Tigray</option>
                    <option value="snnpr">SNNPR</option>
                    <option value="afar">Afar</option>
                    <option value="somali">Somali</option>
                    <option value="benishangul">Benishangul-Gumuz</option>
                    <option value="gambela">Gambela</option>
                    <option value="harari">Harari</option>
                    <option value="diredawa">Dire Dawa</option>
                  </select>
                  <div class="error-message">Please select your region</div>
                </div>
              </div>
              <div class="form-col">
                <div class="form-group">
                  <label for="t-city">City/Town <span class="required">*</span></label>
                  <input type="text" id="t-city" name="t-city" required />
                  <div class="error-message">Please enter your city/town</div>
                </div>
              </div>
            </div>

            <div class="form-row">
              <div class="form-col">
                <div class="form-group">
                  <label for="t-subcity">Subcity/Woreda</label>
                  <input type="text" id="t-subcity" name="t-subcity" />
                </div>
              </div>
              <div class="form-col">
                <div class="form-group">
                  <label for="t-kebele">Kebele</label>
                  <input type="text" id="t-kebele" name="t-kebele" />
                </div>
              </div>
            </div>

            <div class="form-group">
              <label for="t-address">Detailed Address <span class="required">*</span></label>
              <textarea
                id="t-address"
                name="t-address"
                rows="3"
                required></textarea>
              <div class="error-message">
                Please enter your detailed address
              </div>
            </div>
          </div>

          <div class="form-section">
            <h3>Rental Preferences</h3>
            <div class="form-row">
              <div class="form-col">
                <div class="form-group">
                  <label for="t-budget">Monthly Budget (ETB)
                    <span class="required">*</span></label>
                  <input type="text" id="t-budget" name="t-budget" required />
                  <div class="error-message">Please enter your budget</div>
                </div>
              </div>
              <div class="form-col">
                <div class="form-group">
                  <label for="t-room-type">Preferred Room Type
                    <span class="required">*</span></label>
                  <select id="t-room-type" name="t-room-type" required>
                    <option value="">Select Room Type</option>
                    <option value="single">Single Room</option>
                    <option value="shared">Shared Room</option>
                    <option value="studio">Studio</option>
                    <option value="1-bed">1 Bedroom</option>
                    <option value="2-bed">2 Bedrooms</option>
                    <option value="3-bed">3+ Bedrooms</option>
                  </select>
                  <div class="error-message">
                    Please select your preferred room type
                  </div>
                </div>
              </div>
            </div>

            <div class="form-group">
              <label for="t-preferred-locations">Preferred Locations (comma separated)</label>
              <input
                type="text"
                id="t-preferred-locations"
                name="t-preferred-locations"
                placeholder="e.g. Bole, Kazanchis, Piazza" />
            </div>

            <div class="form-group">
              <label for="t-occupation">Occupation <span class="required">*</span></label>
              <input
                type="text"
                id="t-occupation"
                name="t-occupation"
                required />
              <div class="error-message">Please enter your occupation</div>
            </div>
          </div>

          <div class="form-section">
            <h3>Account Security</h3>
            <div class="form-row">
              <div class="form-col">
                <div class="form-group">
                  <label for="t-password">Password <span class="required">*</span></label>
                  <input
                    type="password"
                    id="t-password"
                    name="t-password"
                    required />
                  <div class="error-message">
                    Please enter a password (min 8 characters)
                  </div>
                </div>
              </div>
              <div class="form-col">
                <div class="form-group">
                  <label for="t-confirm-password">Confirm Password <span class="required">*</span></label>
                  <input
                    type="password"
                    id="t-confirm-password"
                    name="t-confirm-password"
                    required />
                  <div class="error-message">Passwords do not match</div>
                </div>
              </div>
            </div>
          </div>

          <div class="form-group">
            <div class="checkbox-group">
              <input type="checkbox" id="t-terms" name="t-terms" required />
              <label for="t-terms">I agree to the <a href="#" class="terms-link">Terms of Service</a> and
                <a href="#" class="terms-link">Privacy Policy</a>
                <span class="required">*</span></label>
            </div>
            <div class="error-message">
              You must agree to the terms and conditions
            </div>
          </div>

          <div class="form-actions">
            <button type="button" class="btn btn-secondary">Cancel</button>
            <button type="submit" class="btn btn-primary">
              Register as Tenant
            </button>
          </div>
        </form>
      </div>

      <!-- Homeowner Registration Form -->
      <div id="homeowner-form" class="form-content">
        <form
          id="homeownerRegistrationForm"
          method="post"
          action="Backend/register.php"
          enctype="multipart/form-data">
          <div class="form-section">
            <h3>Personal Information</h3>
            <div class="form-row">
              <div class="form-col">
                <div class="form-group">
                  <label for="h-first-name">First Name <span class="required">*</span></label>
                  <input
                    type="text"
                    id="h-first-name"
                    name="h-first-name"
                    required />
                  <div class="error-message">
                    Please enter your first name
                  </div>
                </div>
              </div>
              <div class="form-col">
                <div class="form-group">
                  <label for="h-last-name">Last Name <span class="required">*</span></label>
                  <input
                    type="text"
                    id="h-last-name"
                    name="h-last-name"
                    required />
                  <div class="error-message">Please enter your last name</div>
                </div>
              </div>
            </div>

            <div class="form-row">
              <div class="form-col">
                <div class="form-group">
                  <label for="h-dob">Date of Birth <span class="required">*</span></label>
                  <input type="date" id="h-dob" name="h-dob" required />
                  <div class="error-message">
                    Please enter your date of birth
                  </div>
                </div>
              </div>
              <div class="form-col">
                <div class="form-group">
                  <label for="h-gender">Gender <span class="required">*</span></label>
                  <select id="h-gender" name="h-gender" required>
                    <option value="">Select Gender</option>
                    <option value="male">Male</option>
                    <option value="female">Female</option>
                    <option value="other">Other</option>
                  </select>
                  <div class="error-message">Please select your gender</div>
                </div>
              </div>
            </div>

            <div class="form-row">
              <div class="form-col">
                <div class="form-group">
                  <label for="h-phone">Phone Number <span class="required">*</span></label>
                  <input type="tel" id="h-phone" name="h-phone" required />
                  <div class="error-message">
                    Please enter a valid phone number
                  </div>
                </div>
              </div>
              <div class="form-col">
                <div class="form-group">
                  <label for="h-email">Email Address <span class="required">*</span></label>
                  <input type="email" id="h-email" name="h-email" required />
                  <div class="error-message">
                    Please enter a valid email address
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div class="form-section">
            <h3>Identification Documents</h3>
            <div class="form-row">
              <div class="form-col">
                <div class="form-group">
                  <label for="h-id-type">ID Type <span class="required">*</span></label>
                  <select id="h-id-type" name="h-id-type" required>
                    <option value="">Select ID Type</option>
                    <option value="national">National ID</option>
                    <option value="passport">Passport</option>
                    <option value="driving">Driving License</option>
                  </select>
                  <div class="error-message">Please select your ID type</div>
                </div>
              </div>
              <div class="form-col">
                <div class="form-group">
                  <label for="h-id-number">ID Number <span class="required">*</span></label>
                  <input
                    type="text"
                    id="h-id-number"
                    name="h-id-number"
                    required />
                  <div class="error-message">Please enter your ID number</div>
                </div>
              </div>
            </div>

            <div class="form-group">
              <label>Upload ID Document (Front & Back)
                <span class="required">*</span></label>
              <div
                class="photo-upload"
                onclick="document.getElementById('h-id-front').click()">
                <div class="photo-upload-icon">📄</div>
                <p>Click to upload ID document photos</p>
                <small>Max file size: 5MB (JPEG, PNG, PDF)</small>
                <input
                  type="file"
                  id="h-id-front"
                  name="h-id-front"
                  accept="image/*,.pdf"
                  style="display: none"
                  required />
                <input
                  type="file"
                  id="h-id-back"
                  name="h-id-back"
                  accept="image/*,.pdf"
                  style="display: none" />
              </div>
              <div class="photo-preview" id="h-id-preview"></div>
            </div>

            <div class="form-group">
              <label>Upload Recent Photo (4×3)
                <span class="required">*</span></label>
              <div
                class="photo-upload"
                onclick="document.getElementById('h-photo').click()">
                <div class="photo-upload-icon">📷</div>
                <p>Click to upload your photo (4×3 aspect ratio)</p>
                <small>Max file size: 5MB (JPEG, PNG)</small>
                <input
                  type="file"
                  id="h-photo"
                  name="h-photo"
                  accept="image/*"
                  style="display: none"
                  required />
              </div>
              <div class="photo-preview" id="h-photo-preview"></div>
            </div>
          </div>

          <div class="form-section">
            <h3>Property Ownership Verification</h3>
            <div class="form-group">
              <label for="h-ownership-proof">Proof of Ownership <span class="required">*</span></label>
              <select
                id="h-ownership-proof"
                name="h-ownership-proof"
                required>
                <option value="">Select Proof Type</option>
                <option value="title-deed">Title Deed</option>
                <option value="lease-agreement">Lease Agreement</option>
                <option value="municipal-certificate">
                  Municipal Certificate
                </option>
                <option value="other">Other Legal Document</option>
              </select>
              <div class="error-message">
                Please select proof of ownership
              </div>
            </div>

            <div class="form-group">
              <label>Upload Ownership Document
                <span class="required">*</span></label>
              <div
                class="photo-upload"
                onclick="document.getElementById('h-ownership-doc').click()">
                <div class="photo-upload-icon">📑</div>
                <p>Click to upload ownership document</p>
                <small>Max file size: 5MB (JPEG, PNG, PDF)</small>
                <input
                  type="file"
                  id="h-ownership-doc"
                  name="h-ownership-doc"
                  accept="image/*,.pdf"
                  style="display: none"
                  required />
              </div>
              <div class="photo-preview" id="h-ownership-preview"></div>
            </div>
          </div>

          <div class="form-section">
            <h3>Current Address</h3>
            <div class="form-row">
              <div class="form-col">
                <div class="form-group">
                  <label for="h-region">Region <span class="required">*</span></label>
                  <select id="h-region" name="h-region" required>
                    <option value="">Select Region</option>
                    <option value="addis">Addis Ababa</option>
                    <option value="oromia">Oromia</option>
                    <option value="amhara">Amhara</option>
                    <option value="tigray">Tigray</option>
                    <option value="snnpr">SNNPR</option>
                    <option value="afar">Afar</option>
                    <option value="somali">Somali</option>
                    <option value="benishangul">Benishangul-Gumuz</option>
                    <option value="gambela">Gambela</option>
                    <option value="harari">Harari</option>
                    <option value="diredawa">Dire Dawa</option>
                  </select>
                  <div class="error-message">Please select your region</div>
                </div>
              </div>
              <div class="form-col">
                <div class="form-group">
                  <label for="h-city">City/Town <span class="required">*</span></label>
                  <input type="text" id="h-city" name="h-city" required />
                  <div class="error-message">Please enter your city/town</div>
                </div>
              </div>
            </div>

            <div class="form-row">
              <div class="form-col">
                <div class="form-group">
                  <label for="h-subcity">Subcity/Woreda</label>
                  <input type="text" id="h-subcity" name="h-subcity" />
                </div>
              </div>
              <div class="form-col">
                <div class="form-group">
                  <label for="h-kebele">Kebele</label>
                  <input type="text" id="h-kebele" name="h-kebele" />
                </div>
              </div>
            </div>

            <div class="form-group">
              <label for="h-address">Detailed Address <span class="required">*</span></label>
              <textarea
                id="h-address"
                name="h-address"
                rows="3"
                required></textarea>
              <div class="error-message">
                Please enter your detailed address
              </div>
            </div>
          </div>

          <div class="form-section">
            <h3>Account Security</h3>
            <div class="form-row">
              <div class="form-col">
                <div class="form-group">
                  <label for="h-password">Password <span class="required">*</span></label>
                  <input
                    type="password"
                    id="h-password"
                    name="h-password"
                    required />
                  <div class="error-message">
                    Please enter a password (min 8 characters)
                  </div>
                </div>
              </div>
              <div class="form-col">
                <div class="form-group">
                  <label for="h-confirm-password">Confirm Password <span class="required">*</span></label>
                  <input
                    type="password"
                    id="h-confirm-password"
                    name="h-confirm-password"
                    required />
                  <div class="error-message">Passwords do not match</div>
                </div>
              </div>
            </div>
          </div>

          <div class="form-group">
            <div class="checkbox-group">
              <input type="checkbox" id="h-terms" name="h-terms" required />
              <label for="h-terms">I agree to the <a href="#" class="terms-link">Terms of Service</a> and
                <a href="#" class="terms-link">Privacy Policy</a>
                <span class="required">*</span></label>
            </div>
            <div class="error-message">
              You must agree to the terms and conditions
            </div>
          </div>

          <div class="form-actions">
            <button type="button" class="btn btn-secondary">Cancel</button>
            <button type="submit" class="btn btn-primary">
              Register as Homeowner
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Terms & Conditions Modal -->
  <div id="termsModal" class="modal">
    <div class="modal-content">
      <span class="close">&times;</span>
      <h2>Terms & Conditions</h2>
      <<div class="terms-content">
        <h3>For Tenants</h3>

        <h4>1. Rent Payment</h4>
        <p>Rent must be paid on or before the due date stated in the lease.</p>
        <p>Late payments will incur a penalty of X% if not paid within [Y] days.</p>
        <p>Three or more late payments may lead to eviction or police involvement (as per local laws).</p>

        <h4>2. Property Use & Care</h4>
        <p>Tenants must take reasonable care of the property. Avoid:</p>
        <ul>
          <li>Intentional damage (repair costs are the tenant's responsibility).</li>
          <li>Illegal activities (may result in immediate eviction and legal action).</li>
        </ul>
        <p>Report any maintenance issues promptly to avoid being held responsible for further damage.</p>

        <h4>3. Lease Agreement Rules</h4>
        <p>Subletting is not allowed without written approval from the homeowner.</p>

        <h4>4. Privacy and Legal Sharing</h4>
        <p>When applying for rent, your personal information may be shared with legal institutions and homeowners for verification and legal compliance purposes.</p>

        <h3>For Homeowners</h3>

        <h4>1. Rent Price Stability</h4>
        <p>Rent cannot be increased for 2 years from the lease start date unless:</p>
        <ul>
          <li>There are government-mandated changes (e.g., inflation adjustment).</li>
          <li>There are major property upgrades (must provide proof and give 60-day written notice).</li>
        </ul>

        <h4>2. Lease Termination</h4>
        <p>A lease cannot be terminated within the first 3 months, unless:</p>
        <ul>
          <li>The tenant violates lease terms (e.g., non-payment, illegal activity).</li>
          <li>The property becomes uninhabitable (e.g., due to natural disaster).</li>
        </ul>
        <p>Early termination requires:</p>
        <ul>
          <li>60-day written notice to the tenant.</li>
          <li>Full refund of the security deposit, if applicable.</li>
        </ul>

        <h4>3. Fee Transparency</h4>
        <p>All fees (e.g., maintenance, utilities) must be clearly listed in the lease agreement.</p>

        <h4>4. Privacy and Legal Sharing</h4>
        <p>Homeowners may receive tenant personal information during the application process, which must be used strictly for rental verification and legal purposes in accordance with privacy laws.</p>
    </div>

  </div>
  </div>

  <script>
    // Tab switching functionality
    function switchFormTab(tab) {
      // Hide all form contents
      document.querySelectorAll(".form-content").forEach((content) => {
        content.classList.remove("active");
      });

      // Deactivate all tabs
      document.querySelectorAll(".form-tab").forEach((tabElement) => {
        tabElement.classList.remove("active");
      });

      // Activate selected tab
      document.getElementById(tab + "-form").classList.add("active");
      event.currentTarget.classList.add("active");
    }

    // File upload preview functionality
    function setupFileUpload(inputId, previewId, isMultiple = false) {
      const input = document.getElementById(inputId);
      const preview = document.getElementById(previewId);

      input.addEventListener("change", function(e) {
        preview.innerHTML = "";

        if (isMultiple) {
          for (let i = 0; i < this.files.length; i++) {
            const file = this.files[i];
            if (file.type.match("image.*")) {
              const reader = new FileReader();

              reader.onload = function(e) {
                const previewItem = document.createElement("div");
                previewItem.className = "photo-preview-item";

                const img = document.createElement("img");
                img.src = e.target.result;

                const removeBtn = document.createElement("div");
                removeBtn.className = "remove-btn";
                removeBtn.innerHTML = "×";
                removeBtn.onclick = function() {
                  previewItem.remove();
                  // Need to handle file list update for proper form submission
                };

                previewItem.appendChild(img);
                previewItem.appendChild(removeBtn);
                preview.appendChild(previewItem);
              };

              reader.readAsDataURL(file);
            }
          }
        } else {
          const file = this.files[0];
          if (file && file.type.match("image.*")) {
            const reader = new FileReader();

            reader.onload = function(e) {
              const previewItem = document.createElement("div");
              previewItem.className = "photo-preview-item";

              const img = document.createElement("img");
              img.src = e.target.result;

              const removeBtn = document.createElement("div");
              removeBtn.className = "remove-btn";
              removeBtn.innerHTML = "×";
              removeBtn.onclick = function() {
                previewItem.remove();
                input.value = "";
              };

              previewItem.appendChild(img);
              previewItem.appendChild(removeBtn);
              preview.appendChild(previewItem);
            };

            reader.readAsDataURL(file);
          }
        }
      });
    }

    // Initialize file upload previews
    setupFileUpload("t-id-front", "t-id-preview");
    setupFileUpload("t-id-back", "t-id-preview");
    setupFileUpload("t-photo", "t-photo-preview");
    setupFileUpload("h-id-front", "h-id-preview");
    setupFileUpload("h-id-back", "h-id-preview");
    setupFileUpload("h-photo", "h-photo-preview");
    setupFileUpload("h-ownership-doc", "h-ownership-preview");

    // Form validation
    function validateForm(formId) {
      const form = document.getElementById(formId);
      let isValid = true;

      // Validate required fields
      form.querySelectorAll("[required]").forEach((field) => {
        const errorMsg = field.parentElement.querySelector(".error-message");

        if (!field.value) {
          errorMsg.style.display = "block";
          isValid = false;
        } else {
          errorMsg.style.display = "none";
        }
      });

      // Validate password match
      if (formId === "tenantRegistrationForm") {
        const password = document.getElementById("t-password");
        const confirmPassword = document.getElementById("t-confirm-password");
        const errorMsg =
          confirmPassword.parentElement.querySelector(".error-message");

        if (password.value !== confirmPassword.value) {
          errorMsg.style.display = "block";
          isValid = false;
        } else {
          errorMsg.style.display = "none";
        }
      } else if (formId === "homeownerRegistrationForm") {
        const password = document.getElementById("h-password");
        const confirmPassword = document.getElementById("h-confirm-password");
        const errorMsg =
          confirmPassword.parentElement.querySelector(".error-message");

        if (password.value !== confirmPassword.value) {
          errorMsg.style.display = "block";
          isValid = false;
        } else {
          errorMsg.style.display = "none";
        }
      }

      return isValid;
    }

    // Form submission
    document
      .getElementById("tenantRegistrationForm")
      .addEventListener("submit", function(e) {
        if (!validateForm("tenantRegistrationForm")) {
          e.preventDefault();
          return false;
        }
      });

    document
      .getElementById("homeownerRegistrationForm")
      .addEventListener("submit", function(e) {
        if (!validateForm("homeownerRegistrationForm")) {
          e.preventDefault();
          return false;
        }
      });

    // Enhanced validation for specific fields
    function validateEmail(email) {
      const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
      return re.test(email);
    }

    function validatePhone(phone) {
      const re = /^[0-9]{10,15}$/;
      return re.test(phone);
    }

    // Add event listeners for real-time validation
    document.getElementById("t-email").addEventListener("blur", function() {
      const errorMsg = this.parentElement.querySelector(".error-message");
      if (!validateEmail(this.value)) {
        errorMsg.textContent = "Please enter a valid email address";
        errorMsg.style.display = "block";
      } else {
        errorMsg.style.display = "none";
      }
    });

    document.getElementById("h-email").addEventListener("blur", function() {
      const errorMsg = this.parentElement.querySelector(".error-message");
      if (!validateEmail(this.value)) {
        errorMsg.textContent = "Please enter a valid email address";
        errorMsg.style.display = "block";
      } else {
        errorMsg.style.display = "none";
      }
    });

    document.getElementById("t-phone").addEventListener("blur", function() {
      const errorMsg = this.parentElement.querySelector(".error-message");
      if (!validatePhone(this.value)) {
        errorMsg.textContent =
          "Please enter a valid phone number (10-15 digits)";
        errorMsg.style.display = "block";
      } else {
        errorMsg.style.display = "none";
      }
    });

    document.getElementById("h-phone").addEventListener("blur", function() {
      const errorMsg = this.parentElement.querySelector(".error-message");
      if (!validatePhone(this.value)) {
        errorMsg.textContent =
          "Please enter a valid phone number (10-15 digits)";
        errorMsg.style.display = "block";
      } else {
        errorMsg.style.display = "none";
      }
    });

    // Password strength validation
    function validatePassword(password) {
      // At least 8 characters, one uppercase, one lowercase, one number
      const re = /^(?=.*\d)(?=.*[a-z])(?=.*[A-Z]).{8,}$/;
      return re.test(password);
    }

    document
      .getElementById("t-password")
      .addEventListener("input", function() {
        const errorMsg = this.parentElement.querySelector(".error-message");
        if (!validatePassword(this.value)) {
          errorMsg.textContent =
            "Password must be at least 8 characters with one uppercase, one lowercase, and one number";
          errorMsg.style.display = "block";
        } else {
          errorMsg.style.display = "none";
        }
      });

    document
      .getElementById("h-password")
      .addEventListener("input", function() {
        const errorMsg = this.parentElement.querySelector(".error-message");
        if (!validatePassword(this.value)) {
          errorMsg.textContent =
            "Password must be at least 8 characters with one uppercase, one lowercase, and one number";
          errorMsg.style.display = "block";
        } else {
          errorMsg.style.display = "none";
        }
      });

    // Terms & Conditions Modal functionality
    document.addEventListener('DOMContentLoaded', function() {
      const termsModal = document.getElementById("termsModal");
      const closeModal = document.querySelector(".close");

      // Get all terms links
      const termsLinks = document.querySelectorAll(".terms-link");

      // Function to open the modal
      function openTermsModal(e) {
        e.preventDefault();
        termsModal.style.display = "block";
        document.body.style.overflow = "hidden"; // Prevent scrolling when modal is open
      }

      // Function to close the modal
      function closeTermsModal() {
        termsModal.style.display = "none";
        document.body.style.overflow = "auto"; // Re-enable scrolling
      }

      // Add click event to all terms links
      termsLinks.forEach(link => {
        link.addEventListener("click", openTermsModal);
      });

      // Close modal when clicking the X
      if (closeModal) {
        closeModal.addEventListener("click", closeTermsModal);
      }

      // Close modal when clicking outside the modal content
      window.addEventListener("click", function(event) {
        if (event.target == termsModal) {
          closeTermsModal();
        }
      });

      // Close modal with Escape key
      document.addEventListener("keydown", function(event) {
        if (event.key === "Escape" && termsModal.style.display === "block") {
          closeTermsModal();
        }
      });

      // Initialize date of birth fields
      const today = new Date();
      const minDate = new Date();
      minDate.setFullYear(today.getFullYear() - 18);

      const maxDate = new Date();
      maxDate.setFullYear(today.getFullYear() - 100);

      document.getElementById("t-dob").max = minDate.toISOString().split("T")[0];
      document.getElementById("h-dob").max = minDate.toISOString().split("T")[0];
      document.getElementById("t-dob").min = maxDate.toISOString().split("T")[0];
      document.getElementById("h-dob").min = maxDate.toISOString().split("T")[0];
    });
  </script>
</body>

</html>