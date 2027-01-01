/** Tipe data Phase 1D - Wilayah, Rumah, KK, Warga, Peristiwa, Dokumen, Impor. */

export interface RwProfile {
  id: number;
  code: string;
  name: string;
  villageName: string | null;
  subdistrictName: string | null;
  regencyName: string | null;
  provinceName: string | null;
  isActive: boolean;
  ringkas: boolean;
  address?: string | null;
  phone?: string | null;
  email?: string | null;
  logoFileId?: number | null;
}

export interface RwProfileUpdateInput {
  code?: string;
  name?: string;
  village_name?: string | null;
  subdistrict_name?: string | null;
  regency_name?: string | null;
  province_name?: string | null;
  address?: string | null;
  phone?: string | null;
  email?: string | null;
}

export interface RtItem {
  id: number;
  rwId: number;
  rtNumber: string;
  name: string | null;
  isActive: boolean;
  ringkas: boolean;
  addressDescription?: string | null;
  housesCount?: number | null;
  householdsCount?: number | null;
}

export interface RtInput {
  rt_number?: string;
  name?: string | null;
  address_description?: string | null;
  is_active?: boolean;
}

export interface HouseItem {
  id: number;
  rtId: number;
  houseCode: string | null;
  streetName: string | null;
  houseNumber: string | null;
  blockName: string | null;
  addressDetail: string | null;
  occupancyStatus: string | null;
  notes: string | null;
  householdsCount: number | null;
}

export interface HouseInput {
  rt_id?: number;
  house_code?: string | null;
  street_name?: string | null;
  house_number?: string | null;
  block_name?: string | null;
  address_detail?: string | null;
  occupancy_status?: string;
  notes?: string | null;
}

export interface HouseholdHeadSummary {
  id: number;
  fullName: string;
  maskedNik: string | null;
}

export interface HouseholdItem {
  id: number;
  rwId: number;
  rtId: number;
  houseId: number | null;
  maskedKk: string | null;
  headResidentId: number | null;
  headResident: HouseholdHeadSummary | null;
  householdStatus: string;
  addressOverride: string | null;
  movedInAt: string | null;
  movedOutAt: string | null;
  notes: string | null;
  residentsCount: number | null;
  createdAt: string | null;
  updatedAt: string | null;
}

export interface HouseholdCreateInput {
  rt_id: number;
  house_id?: number | null;
  kk_number: string;
  household_status?: string;
  address_override?: string | null;
  moved_in_at?: string | null;
  moved_out_at?: string | null;
  notes?: string | null;
}

export interface HouseholdUpdateInput {
  house_id?: number | null;
  kk_number?: string;
  head_resident_id?: number | null;
  household_status?: string;
  address_override?: string | null;
  moved_in_at?: string | null;
  moved_out_at?: string | null;
  notes?: string | null;
}

export interface ResidentItem {
  id: number;
  rwId: number;
  householdId: number | null;
  rtId: number | null;
  maskedNik: string | null;
  maskedPhone: string | null;
  fullName: string;
  gender: string | null;
  birthPlace: string | null;
  birthDate: string | null;
  maritalStatus: string | null;
  occupation: string | null;
  relationshipToHead: string | null;
  residentStatus: string;
  isHouseholdHead: boolean;
  notes: string | null;
  createdAt: string | null;
  updatedAt: string | null;
}

export interface NewResidentInput {
  nik: string;
  full_name: string;
  gender?: string | null;
  birth_place?: string | null;
  birth_date?: string | null;
  marital_status?: string | null;
  occupation?: string | null;
  relationship_to_head?: string | null;
  phone?: string | null;
  resident_status?: string;
  is_household_head?: boolean;
  notes?: string | null;
}

export interface ResidentCreateInput extends NewResidentInput {
  household_id: number;
}

export interface ResidentUpdateInput {
  household_id?: number;
  nik?: string | null;
  full_name?: string;
  gender?: string | null;
  birth_place?: string | null;
  birth_date?: string | null;
  marital_status?: string | null;
  occupation?: string | null;
  relationship_to_head?: string | null;
  phone?: string | null;
  resident_status?: string;
  is_household_head?: boolean;
  notes?: string | null;
}

export interface ResidentEventItem {
  id: number;
  residentId: number;
  eventType: string;
  eventDate: string | null;
  originAddress: string | null;
  destinationAddress: string | null;
  destinationRtId: number | null;
  destinationRt: { id: number; rtNumber: string } | null;
  notes: string | null;
  recordedBy: number | null;
  recorderName: string | null;
  createdAt: string | null;
  resident: {
    id: number;
    fullName: string;
    maskedNik: string | null;
    residentStatus: string;
    householdId: number | null;
  } | null;
}

export interface ResidentEventCreateInput {
  event_type: "birth" | "death" | "move_in" | "move_out";
  event_date: string;
  resident_id?: number;
  replacement_head_resident_id?: number;
  origin_address?: string;
  destination_address?: string;
  destination_rt_id?: number;
  notes?: string;
  new_resident?: NewResidentInput;
}

export interface ResidentDocumentItem {
  id: number;
  residentId: number;
  residentEventId: number | null;
  documentType: string;
  documentDate: string | null;
  notes: string | null;
  uploadedBy: number | null;
  createdAt: string | null;
  fileId: number;
  mimeType: string | null;
  sizeBytes: number | null;
  downloadUrl: string;
}

export interface ResidentDocumentUploadInput {
  file: File;
  documentType: string;
  documentDate?: string;
  notes?: string;
  residentEventId?: number;
}

export type ImportType = "houses" | "households" | "residents";

export interface ImportBatchItem {
  id: number;
  rwId: number;
  rtId: number | null;
  rtNumber: string | null;
  importType: ImportType;
  sourceFilename: string;
  totalRows: number;
  validRows: number;
  invalidRows: number;
  importedRows: number;
  status: string;
  createdBy: number;
  creatorName: string | null;
  createdAt: string | null;
  completedAt: string | null;
}

export interface ImportRowItem {
  id: number;
  batchId: number;
  rowNumber: number;
  validationStatus: string;
  validationErrors: Record<string, string[]>;
  importedEntityType: string | null;
  importedEntityId: number | null;
  importedAt: string | null;
  preview: Record<string, unknown>;
}

export interface PageMeta {
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
}

export interface PagedResult<T> {
  items: T[];
  meta: PageMeta;
}
